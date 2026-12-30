<?php

namespace Tests\Arquitectura;

use Core\Api\EvitarRepetidos;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;

final class RutasDeLaApi
{
    private const array FUERA_DE_V1 = ['up'];

    private const array SIN_CLAVE = [
        'v1/sync/carga' => 'lleva operacion_uuid',
        'v1/dispositivos/registro' => 'el código de enlace sirve una sola vez',
        'v1/prospectos' => 'es público y no tiene empresa',
        'v1/ia/pedido-whatsapp' => 'solo propone, no crea',
    ];

    /**
     * @param  iterable<Route>  $rutas
     * @return list<string>
     */
    public static function incumplimientos(iterable $rutas): array
    {
        app(Kernel::class);
        $hallazgos = [];
        foreach ($rutas as $ruta) {
            $metodos = array_diff($ruta->methods(), ['HEAD']);
            foreach (self::motivos($ruta, $metodos) as $motivo) {
                $hallazgos[] = implode('|', $metodos)." {$ruta->uri()}: $motivo";
            }
        }

        return $hallazgos;
    }

    /**
     * @param  array<string>  $metodos
     * @return list<string>
     */
    private static function motivos(Route $ruta, array $metodos): array
    {
        $uri = $ruta->uri();
        $protegida = in_array(EvitarRepetidos::class, app(Router::class)->gatherRouteMiddleware($ruta), true);

        return array_keys(array_filter([
            'no empieza por v1/' => ! str_starts_with($uri, 'v1/') && ! in_array($uri, self::FUERA_DE_V1, true),
            'usa DELETE' => in_array('DELETE', $metodos, true),
            'usa PUT' => in_array('PUT', $metodos, true),
            'no usa evitar-repetidos' => in_array('POST', $metodos, true) && ! $protegida && ! isset(self::SIN_CLAVE[$uri]),
        ]));
    }
}
