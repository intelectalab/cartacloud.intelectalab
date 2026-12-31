<?php

namespace Pos\Api\Exportacion;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;

final class ConsultaInterna
{
    /** @var array<string, array<string, mixed>> */
    private array $leidas = [];

    public function __construct(private readonly Application $aplicacion, private readonly Router $rutas) {}

    /**
     * @param  array<string, string>  $filtros
     * @return list<array<string, mixed>>
     */
    public function filas(string $ruta, string $campo, array $filtros, int $maximo): array
    {
        $filas = [];
        $cursor = null;
        do {
            $respuesta = $this->leer($ruta, $cursor === null ? $filtros : [...$filtros, 'cursor' => $cursor]);
            $pagina = $respuesta[$campo] ?? [];
            foreach (is_array($pagina) ? $pagina : [] as $fila) {
                $filas[] = (array) $fila;
            }
            $cursor = $respuesta['siguiente_cursor'] ?? null;
        } while (is_string($cursor) && count($filas) <= $maximo);

        return $filas;
    }

    /**
     * @param  array<string, string>  $filtros
     * @return array<string, mixed>
     */
    private function leer(string $ruta, array $filtros): array
    {
        $direccion = "/v1/$ruta?".http_build_query([...$filtros, 'limite' => config()->integer('api.limite_maximo')]);

        return $this->leidas[$direccion] ??= $this->pedir($direccion);
    }

    /** @return array<string, mixed> */
    private function pedir(string $direccion): array
    {
        $original = $this->aplicacion->make(Request::class);
        $consulta = Request::create($direccion, 'GET', server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => (string) $original->header('Authorization')]);
        $this->aplicacion->instance('request', $consulta);
        try {
            $respuesta = $this->rutas->dispatch($consulta);
        } finally {
            $this->aplicacion->instance('request', $original);
        }
        $contenido = json_decode((string) $respuesta->getContent(), true);
        $contenido = is_array($contenido) ? $contenido : [];
        if (! $respuesta->isOk()) {
            throw $respuesta->exception ?? Problema::de(CodigoDeError::ErrorInterno);
        }

        return $contenido;
    }
}
