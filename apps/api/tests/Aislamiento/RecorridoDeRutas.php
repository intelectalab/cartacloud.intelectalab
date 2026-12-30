<?php

namespace Tests\Aislamiento;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route as Rutas;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class RecorridoDeRutas
{
    /** @return list<string> */
    public static function fugas(EmpresaDePrueba $propia, EmpresaDePrueba $ajena): array
    {
        $fugas = [];
        foreach (Rutas::getRoutes()->getRoutes() as $ruta) {
            if (in_array('GET', $ruta->methods(), true) && str_starts_with($ruta->uri(), 'v1/')) {
                foreach (self::revisar($ruta, $propia, $ajena) as $motivo) {
                    $fugas[] = $ruta->uri().": $motivo";
                }
            }
        }

        return $fugas;
    }

    /** @return list<string> */
    private static function revisar(Route $ruta, EmpresaDePrueba $propia, EmpresaDePrueba $ajena): array
    {
        $propios = [];
        $ajenos = [];
        foreach ($ruta->parameterNames() as $parametro) {
            $dato = Str::camel(Str::beforeLast(Str::snake($parametro), '_id')).'Id';
            if (! property_exists(EmpresaDePrueba::class, $dato)) {
                return ["no se sabe completar el parámetro $parametro"];
            }
            $propios[$parametro] = $propia->$dato;
            $ajenos[$parametro] = $ajena->$dato;
        }

        $motivos = self::datosAjenos(self::pedir($ruta, $propios), $ajena);
        foreach ($ajenos as $parametro => $valor) {
            $estado = self::pedir($ruta, [...$propios, $parametro => $valor])->getStatusCode();
            if ($estado !== Response::HTTP_NOT_FOUND) {
                $motivos[] = "responde $estado al pedir $parametro ajeno";
            }
        }
        if ($motivos === [] && count($ajenos) > 1) {
            $estado = self::pedir($ruta, $ajenos)->getStatusCode();
            if ($estado !== Response::HTTP_NOT_FOUND) {
                $motivos[] = "responde $estado al pedir todo ajeno";
            }
        }

        return $motivos;
    }

    /** @return list<string> */
    private static function datosAjenos(Response $respuesta, EmpresaDePrueba $ajena): array
    {
        if (! $respuesta->isSuccessful()) {
            return ['responde '.$respuesta->getStatusCode().' con datos propios'];
        }
        $contenido = json_decode((string) $respuesta->getContent(), true);
        if (! is_array($contenido)) {
            return ['no responde JSON y no se puede revisar'];
        }

        $idsAjenos = array_map(strval(...), array_values((array) $ajena));
        $motivos = [];
        foreach (Arr::dot($contenido) as $ruta => $valor) {
            if (preg_match('/(^|\.|_)id$/', (string) $ruta) && in_array((string) $valor, $idsAjenos, true)) {
                $motivos[] = "muestra un dato ajeno en $ruta";
            }
        }

        return $motivos;
    }

    /** @param  array<string, int|string>  $parametros */
    private static function pedir(Route $ruta, array $parametros): Response
    {
        $uri = preg_replace_callback(
            '/\{(\w+)[^}]*\}/',
            fn (array $partes) => rawurlencode((string) $parametros[$partes[1]]),
            $ruta->uri(),
        );
        $peticion = Request::create("/$uri", server: ['HTTP_ACCEPT' => 'application/json']);

        return app(Kernel::class)->handle($peticion);
    }
}
