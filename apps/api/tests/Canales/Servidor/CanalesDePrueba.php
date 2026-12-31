<?php

namespace Tests\Canales\Servidor;

use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Pos\Application\Canales\AdministrarEnlaces;
use Pos\Application\Canales\Fila;
use Pos\Application\Canales\RecibirPedido;
use Pos\Application\Canales\Reservar;
use Pos\Domain\Canales\CanalPropio;
use Pos\Infrastructure\Canales\EnlacePublico;
use Pos\Infrastructure\Canales\ZonaDeReparto;
use Pos\Infrastructure\Carta\Agotado;
use Pos\Infrastructure\Carta\ListaDePrecio;
use Pos\Infrastructure\Carta\Modificador;
use Pos\Infrastructure\Carta\Precio;
use Pos\Infrastructure\Permisos\Local;
use Tests\Aislamiento\EmpresaDePrueba;
use Tests\Caja\Servidor\TurnoDePrueba;
use Tests\Carta\CartaDePrueba;

final class CanalesDePrueba
{
    public static function abrir(EmpresaDePrueba $empresa): EmpresaDePrueba
    {
        $empresa = $empresa->con(...CartaDePrueba::crear($empresa));

        return Tenancy::ejecutarComo($empresa->id, function () use ($empresa): EmpresaDePrueba {
            self::encender($empresa);
            Agotado::query()->update(['hasta' => DB::raw('now()')]);
            $lista = ListaDePrecio::query()->create(['nombre' => 'Delivery', 'canal' => 'delivery'])->id;
            Precio::query()->create(['lista_precio_id' => $lista, 'producto_id' => $empresa->productoId, 'precio_cent' => 4000, 'vigente_desde' => '2026-01-01 00:00:00+00']);
            Modificador::query()->create(['grupo_id' => $empresa->grupoId, 'nombre' => 'Bien cocido', 'precio_cent' => 250]);
            $zona = ZonaDeReparto::query()->create(['local_id' => $empresa->localId, 'nombre' => 'Miraflores', 'costo_cent' => 700])->id;

            return $empresa->con(zonaId: $zona);
        });
    }

    public static function encender(EmpresaDePrueba $empresa): void
    {
        DB::table('empresa_regimen')->insertOrIgnore(['tenant_id' => $empresa->id, 'regimen' => 'general', 'vigente_desde' => '2026-01-01']);
        Local::query()->whereKey($empresa->localId)->update([
            'carta_publica' => true, 'pide_en_mesa' => true, 'pide_para_llevar' => true, 'pide_delivery' => true, 'pide_autopedido' => true,
            'recibe_reservas' => true, 'usa_fila' => true, 'reserva_desde' => '12:00', 'reserva_hasta' => '22:00',
        ]);
        AdministrarEnlaces::completar($empresa->localId);
    }

    public static function abrirTurno(EmpresaDePrueba $empresa, int $personaId): void
    {
        TurnoDePrueba::abrir($empresa, $personaId);
    }

    public static function agregarA(EmpresaDePrueba $empresa): EmpresaDePrueba
    {
        return Tenancy::ejecutarComo($empresa->id, function () use ($empresa): EmpresaDePrueba {
            self::encender($empresa);
            $local = Local::query()->findOrFail($empresa->localId);
            Agotado::query()->update(['hasta' => DB::raw('now()')]);
            $enlace = EnlacePublico::query()->where('tipo', 'mesa')->sole();
            $pedido = app(RecibirPedido::class)->recibir($enlace, CanalPropio::QrDeMesa, [
                'lineas' => [['producto_id' => $empresa->productoId, 'cantidad' => 1, 'opciones' => [self::opcion($empresa)]]], 'total_cent' => 3500,
            ]);
            $reserva = Reservar::desdeElPanel($local, ['ambiente_id' => $empresa->ambienteId, 'fecha' => self::manana(), 'hora' => '20:00', 'personas' => 2, 'nombre' => 'Rosa']);
            $espera = Fila::unirse($local, ['nombre' => 'Rosa', 'personas' => 2]);
            $zona = ZonaDeReparto::query()->create(['local_id' => $empresa->localId, 'nombre' => 'Miraflores', 'costo_cent' => 700]);
            Agotado::query()->create(['local_id' => $empresa->localId, 'producto_id' => $empresa->productoId]);
            PersonaActual::olvidar();

            return $empresa->con(zonaId: $zona->id, reservaId: $reserva->id, pedidoId: $pedido->id, esperaId: $espera->id);
        });
    }

    public static function codigo(EmpresaDePrueba $empresa, string $tipo): string
    {
        return Tenancy::ejecutarComo($empresa->id, fn (): string => EnlacePublico::query()->where('tipo', $tipo)->whereNull('retirado_en')->sole()->codigo);
    }

    public static function opcion(EmpresaDePrueba $empresa, string $nombre = 'A punto'): int
    {
        return Tenancy::ejecutarComo($empresa->id, fn (): int => Modificador::query()->where('nombre', $nombre)->valueOrFail('id'));
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    public static function pedido(EmpresaDePrueba $empresa, string $canal, array $cambios = []): array
    {
        $contacto = $canal === 'qr_mesa' ? [] : ['nombre' => 'Rosa', 'telefono' => '999888777'];
        $entrega = $canal === 'delivery' ? ['zona_id' => $empresa->zonaId, 'direccion' => 'Av. Larco 100', 'referencia' => 'Puerta azul'] : [];

        return [
            'canal' => $canal, ...$contacto, ...$entrega,
            'lineas' => [['producto_id' => $empresa->productoId, 'cantidad' => 2, 'opciones' => [self::opcion($empresa)]]],
            'total_cent' => $canal === 'delivery' ? 8700 : 7000, ...$cambios,
        ];
    }

    /** @param  array<string, mixed>  $datos */
    public static function enviar(string $ruta, array $datos = [], ?string $clave = null): TestResponse
    {
        return test()->withToken('')->postJson("v1/publico/$ruta", $datos, ['Idempotency-Key' => $clave ?? (string) Str::uuid()]);
    }

    public static function leer(string $ruta): TestResponse
    {
        return test()->withToken('')->getJson("v1/publico/$ruta");
    }

    public static function manana(): string
    {
        return now('America/Lima')->addDay()->toDateString();
    }
}
