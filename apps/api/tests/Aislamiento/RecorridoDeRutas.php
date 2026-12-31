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
    private const array PIDEN_LOCAL = ['v1/reportes/anulaciones',
        'v1/existencias',
        'v1/insumos/{insumo}/kardex',
        'v1/reportes/existencias',
        'v1/mermas',
        'v1/reportes/mermas',
        'v1/producciones',
        'v1/recepciones',
        'v1/conteos',
        'v1/ordenes-compra',
        'v1/cuentas-por-pagar',
        'v1/cuentas-por-pagar/cajas',
        'v1/reportes/cuentas-por-pagar',
        'v1/reportes/margen-carta',
        'v1/reportes/ingenieria-menu',
        'v1/enlaces-publicos',
        'v1/pedidos-en-linea',
        'v1/pedidos-en-linea/repartidores',
        'v1/reservas',
        'v1/reservas/horarios',
        'v1/fila',
        'v1/reportes/fila',
        'v1/pronostico',
        'v1/personal/dotacion',
        'v1/anomalias',
    ];

    private const array PUBLICAS = ['v1/sitio', 'v1/sitio/articulos/{articulo}'];

    private const string DE_LOS_CANALES = 'v1/publico/';

    private const string INTERNAS = 'v1/backoffice/';

    private const array PIDEN_EQUIPO = ['v1/sync/descarga'];

    private static ?string $token = null;

    private static ?string $tokenDelEquipo = null;

    private static int $localId = 0;

    /** @return list<string> */
    public static function fugas(EmpresaDePrueba $propia, EmpresaDePrueba $ajena, ?string $token = null, ?string $tokenDelEquipo = null): array
    {
        self::$token = $token;
        self::$tokenDelEquipo = $tokenDelEquipo;
        self::$localId = $propia->localId;
        $fugas = [];
        foreach (Rutas::getRoutes()->getRoutes() as $ruta) {
            if (in_array('GET', $ruta->methods(), true) && str_starts_with($ruta->uri(), 'v1/') && ! str_starts_with($ruta->uri(), self::DE_LOS_CANALES) && ! in_array($ruta->uri(), self::PUBLICAS, true)) {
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
        if (str_starts_with($ruta->uri(), self::INTERNAS)) {
            $estado = self::pedir($ruta, array_fill_keys($ruta->parameterNames(), 1))->getStatusCode();

            return $estado === Response::HTTP_UNAUTHORIZED ? [] : ["responde $estado a la sesión de un restaurante"];
        }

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

        $idsAjenos = array_map(strval(...), array_filter(array_values((array) $ajena)));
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
        $datos = in_array($ruta->uri(), self::PIDEN_LOCAL, true) ? ['local_id' => self::$localId] : [];
        $peticion = Request::create("/$uri", parameters: $datos, server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.(in_array($ruta->uri(), self::PIDEN_EQUIPO, true) ? self::$tokenDelEquipo : self::$token)]);

        return app(Kernel::class)->handle($peticion);
    }
}
