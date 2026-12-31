<?php

namespace Tests\Arquitectura;

use Core\Api\EvitarRepetidos;
use Core\Auth\Interno\ExigirOperador;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Pos\Api\ExigirPermiso;

final class RutasDeLaApi
{
    private const array FUERA_DE_V1 = ['up'];

    private const string INTERNAS = 'v1/backoffice/';

    private const array SIN_CLAVE = [
        'v1/backoffice/sesion' => 'repetirla abre otra sesión y su token no se guarda',
        'v1/backoffice/sesion/cierre' => 'cerrarla dos veces no cambia nada',
        'v1/backoffice/acceso/contrasena' => 'el enlace sirve una sola vez',
        'v1/backoffice/sitio' => 'la dirección de cada página es única',
        'v1/backoffice/sitio/{documento}/estado' => 'repetirla deja el mismo estado',
        'v1/backoffice/sesion/segundo-factor' => 'devuelve un secreto que no se guarda en claro',
        'v1/backoffice/sesion/segundo-factor/confirmacion' => 'el código sirve una sola vez',
        'v1/backoffice/sesion/segundo-factor/baja' => 'quitarla dos veces no cambia nada',
        'v1/backoffice/empresas' => 'el RUC es único y el enlace no se guarda en claro',
        'v1/backoffice/empresas/{empresa}/suscripcion' => 'un cambio igual al vigente se rechaza',
        'v1/backoffice/empresas/{empresa}/enlace' => 'el enlace nuevo anula el anterior y no se guarda en claro',
        'v1/backoffice/empresas/{empresa}/exportacion' => 'solo lee y cada descarga se registra',
        'v1/backoffice/alertas/revision' => 'hay una sola alerta por local y último día',
        'v1/backoffice/alertas/{alerta}/atencion' => 'una alerta atendida no cambia',
        'v1/backoffice/feriados' => 'hay un solo feriado por fecha',
        'v1/backoffice/feriados/{fecha}/retiro' => 'un feriado retirado ya no se encuentra',
        'v1/backoffice/equipo' => 'el enlace nuevo anula el anterior y no se guarda en claro',
        'v1/backoffice/equipo/{operador}/enlace' => 'el enlace nuevo anula el anterior y no se guarda en claro',
        'v1/backoffice/equipo/{operador}/suspension' => 'repetirla deja el mismo estado',
        'v1/backoffice/equipo/{operador}/reactivacion' => 'repetirla deja el mismo estado',
        'v1/backoffice/ia/clave' => 'la clave no puede quedar en ninguna huella guardada',
        'v1/backoffice/ia/topes' => 'repetirla deja el mismo tope',
        'v1/backoffice/correo/conexion' => 'la clave no puede quedar en ninguna huella guardada',
        'v1/backoffice/correo/apagado' => 'apagarlo dos veces no cambia nada',
        'v1/backoffice/prospectos/descarga' => 'solo lee y cada descarga se registra',
        'v1/configuracion/sunat/credencial' => 'la contraseña y la clave SOL no pueden quedar en ninguna huella guardada',
        'v1/exportaciones' => 'solo lee; el archivo no se guarda',
        'v1/franquicias/invitaciones' => 'el código nuevo anula el anterior y no se guarda en claro',
        'v1/mi-marca/invitacion' => 'solo consulta, y su huella permitiría adivinar el código',
        'v1/sync/carga' => 'lleva operacion_uuid',
        'v1/dispositivos/registro' => 'el código de enlace sirve una sola vez',
        'v1/cajas/{caja}/enlace' => 'el código nuevo anula el anterior y no se guarda en claro',
        'v1/equipos-salon/enlace' => 'el código es un secreto que no se guarda en claro',
        'v1/nodo/registro' => 'el código de enlace sirve una sola vez',
        'v1/nodo/contacto' => 'repetirlo deja el mismo estado',
        'v1/nodo/comandas' => 'cada comanda e impresión lleva su identificador',
        'v1/nodos/enlace' => 'el código nuevo anula el anterior y no se guarda en claro',
        'v1/prospectos' => 'es público y no tiene empresa',
        'v1/ia/pedido-whatsapp' => 'solo propone, no crea',
        'v1/sesion' => 'repetirla abre otra sesión y su token no se guarda',
        'v1/sesion/cierre' => 'cerrarla dos veces no cambia nada',
        'v1/sesion/segundo-factor' => 'devuelve un secreto que no se guarda en claro',
        'v1/sesion/segundo-factor/confirmacion' => 'el código sirve una sola vez',
        'v1/sesion/segundo-factor/baja' => 'quitarla dos veces no cambia nada',
        'v1/acceso/contrasena' => 'el enlace sirve una sola vez',
        'v1/usuarios/{usuario}/acceso' => 'el enlace nuevo anula el anterior y no se guarda en claro',
        'v1/usuarios/{usuario}/pin' => 'repetirla deja el mismo PIN, y su huella permitiría adivinarlo',
        'v1/turnos/{turno}/autorizaciones/pin' => 'lleva el id de la autorización, y su huella permitiría adivinar el PIN',
    ];

    private const array SIN_PERMISO = [
        'v1/publico/enlaces/{codigo}' => 'la abre el código público',
        'v1/publico/enlaces/{codigo}/carta' => 'la abre el código público',
        'v1/publico/enlaces/{codigo}/horarios' => 'la abre el código público',
        'v1/publico/enlaces/{codigo}/fila' => 'la abre el código público',
        'v1/publico/enlaces/{codigo}/listos' => 'la abre el código público',
        'v1/publico/enlaces/{codigo}/pedidos' => 'la abre el código público',
        'v1/publico/enlaces/{codigo}/reservas' => 'la abre el código público',
        'v1/publico/pedidos/{seguimiento}' => 'la abre el enlace propio del cliente',
        'v1/publico/pedidos/{seguimiento}/cancelacion' => 'la abre el enlace propio del cliente',
        'v1/publico/reservas/{seguimiento}' => 'la abre el enlace propio del cliente',
        'v1/publico/reservas/{seguimiento}/cancelacion' => 'la abre el enlace propio del cliente',
        'v1/publico/fila/{seguimiento}' => 'la abre el enlace propio del cliente',
        'v1/publico/fila/{seguimiento}/salida' => 'la abre el enlace propio del cliente',
        'v1/backoffice/acceso/contrasena' => 'la autoriza el enlace',
        'v1/backoffice/sesion' => 'es la entrada y la sesión propia',
        'v1/sitio' => 'es el sitio público',
        'v1/sitio/articulos/{articulo}' => 'es el sitio público',
        'v1/sync/carga' => 'la autoriza el dispositivo',
        'v1/sync/descarga' => 'la autoriza el dispositivo',
        'v1/dispositivos/registro' => 'la autoriza el código de enlace',
        'v1/nodo/registro' => 'la autoriza el código de enlace',
        'v1/nodo/contacto' => 'la autoriza el programa del local',
        'v1/nodo/comandas' => 'la autoriza el programa del local',
        'v1/prospectos' => 'es público y no tiene empresa',
        'v1/ia/pedido-whatsapp' => 'la autoriza la integración',
        'v1/sesion' => 'es la entrada y la sesión propia',
        'v1/sesion/cierre' => 'es la sesión propia',
        'v1/sesion/segundo-factor' => 'es la cuenta propia',
        'v1/sesion/segundo-factor/confirmacion' => 'es la cuenta propia',
        'v1/sesion/segundo-factor/baja' => 'es la cuenta propia',
        'v1/acceso/contrasena' => 'la autoriza el enlace',
        'v1/avisos' => 'cada aviso revisa su permiso en cada local',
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
        $pasos = array_map(fn (mixed $paso): string => is_string($paso) ? strtok($paso, ':') : '', app(Router::class)->gatherRouteMiddleware($ruta));
        $protegida = in_array(EvitarRepetidos::class, $pasos, true);
        $permiso = array_search(str_starts_with($uri, self::INTERNAS) ? ExigirOperador::class : ExigirPermiso::class, $pasos, true);
        $exigePermiso = str_starts_with($uri, 'v1/') && ! isset(self::SIN_PERMISO[$uri]);

        return array_keys(array_filter([
            'no empieza por v1/' => ! str_starts_with($uri, 'v1/') && ! in_array($uri, self::FUERA_DE_V1, true),
            'usa DELETE' => in_array('DELETE', $metodos, true),
            'usa PUT' => in_array('PUT', $metodos, true),
            'no usa evitar-repetidos' => in_array('POST', $metodos, true) && ! $protegida && ! isset(self::SIN_CLAVE[$uri]),
            'no declara su permiso' => $exigePermiso && $permiso === false,
            'busca registros antes de comprobar el permiso' => $permiso !== false && $permiso > (array_search(SubstituteBindings::class, $pasos, true) ?: PHP_INT_MAX),
            'evita repetidos antes de comprobar el permiso' => $protegida && $permiso !== false && $permiso > array_search(EvitarRepetidos::class, $pasos, true),
        ]));
    }
}
