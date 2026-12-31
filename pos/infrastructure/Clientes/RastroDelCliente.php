<?php

namespace Pos\Infrastructure\Clientes;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Canales\GrupoEnFila;
use Pos\Infrastructure\Canales\PedidoEnLinea;
use Pos\Infrastructure\Eventos\Adelanto;
use Pos\Infrastructure\Eventos\Cotizacion;
use Pos\Infrastructure\Eventos\Reserva;

final class RastroDelCliente
{
    private const string NOMBRE_ELIMINADO = 'Cliente eliminado';

    /** @return array{visitas: int, total_cent: int, ultima_visita: string|null} */
    public static function consumo(int $clienteId): array
    {
        $fila = self::ventas($clienteId)->where('estado', 'cobrada')
            ->selectRaw('count(*) as visitas, coalesce(sum(total_cent), 0)::bigint as total_cent, max(dia_operativo) as ultima_visita')->first();

        return ['visitas' => (int) ($fila->visitas ?? 0), 'total_cent' => (int) ($fila->total_cent ?? 0), 'ultima_visita' => $fila->ultima_visita ?? null];
    }

    /** @return array<string, list<array<string, mixed>>> */
    public static function historial(int $clienteId): array
    {
        $lista = fn (Builder $filas, string ...$columnas): array => array_values($filas->get($columnas)->map(fn (object $fila): array => (array) $fila)->all());
        $entregas = DB::table('pedido_delivery')->where('pedido_delivery.tenant_id', Tenancy::actual())
            ->whereIn('venta_id', self::ventas($clienteId)->select('id'))->orderBy('dia_operativo');

        return [
            'ventas' => $lista(self::ventas($clienteId)->orderBy('dia_operativo')->orderBy('abierta_en'), 'dia_operativo', 'canal', 'total_cent', 'estado'),
            'entregas' => $lista($entregas, 'dia_operativo', 'direccion', 'referencia', 'telefono'),
            'puntos' => $lista(DB::table('punto_movimiento')->where('tenant_id', Tenancy::actual())->where('cliente_id', $clienteId)->orderBy('id'), 'puntos', 'motivo', 'creado_en'),
            'reservas' => $lista(Reserva::query()->toBase()->where('cliente_id', $clienteId)->orderBy('inicio'), 'nombre', 'telefono', 'personas', 'inicio', 'estado'),
            'cotizaciones' => $lista(Cotizacion::query()->toBase()->where('cliente_id', $clienteId)->orderBy('id'), 'codigo', 'cliente_nombre', 'tipo_evento', 'personas', 'fecha_evento', 'total_cent'),
            'tarjetas_de_regalo' => $lista(TarjetaDeRegalo::query()->toBase()->where('cliente_id', $clienteId)->orderBy('id'), 'saldo_cent', 'vence_en', 'creada_en'),
        ];
    }

    public static function borrar(int $clienteId): void
    {
        $sinContacto = ['direccion' => '', 'referencia' => null];
        DB::table('pedido_delivery')->where('tenant_id', Tenancy::actual())->whereIn('venta_id', self::ventas($clienteId)->select('id'))
            ->update([...$sinContacto, 'telefono' => null]);
        DB::table('marketplace_pedido')->where('tenant_id', Tenancy::actual())->whereIn('venta_id', self::ventas($clienteId)->select('id'))
            ->update(['payload' => '{}']);
        self::borrarDeLosCanales($clienteId);
        self::ventas($clienteId)->update(['cliente_id' => null]);
        Direccion::query()->where('cliente_id', $clienteId)->update([...$sinContacto, 'retirada_en' => DB::raw('coalesce(retirada_en, now())')]);
        Consentimiento::query()->where('cliente_id', $clienteId)->update(['texto_aceptado' => '']);
        Reserva::query()->where('cliente_id', $clienteId)->update(['nombre' => self::NOMBRE_ELIMINADO, 'telefono' => null, 'cliente_id' => null]);
        Adelanto::query()->whereIn('cotizacion_id', Cotizacion::query()->select('id')->where('cliente_id', $clienteId))
            ->update(['anulado_motivo' => DB::raw("case when anulado_motivo is null then null else '' end")]);
        Cotizacion::query()->where('cliente_id', $clienteId)->update(['cliente_nombre' => self::NOMBRE_ELIMINADO, 'cancelada_motivo' => DB::raw("case when cancelada_motivo is null then null else '' end"), 'cliente_id' => null]);
        TarjetaDeRegalo::query()->where('cliente_id', $clienteId)->update(['anulada_motivo' => DB::raw("case when anulada_motivo is null then null else '' end"), 'cliente_id' => null]);
        Cliente::query()->whereKey($clienteId)->update([
            'tipo_doc' => null, 'num_doc' => null, 'nombre' => null, 'telefono' => null, 'correo' => null, 'anonimizado_en' => DB::raw('now()'),
        ]);
    }

    private static function borrarDeLosCanales(int $clienteId): void
    {
        $suTelefono = Cliente::query()->select('telefono')->whereKey($clienteId)->whereNotNull('telefono');
        PedidoEnLinea::query()->where(fn ($suyos) => $suyos->whereIn('telefono', $suTelefono)->orWhereIn('venta_id', self::ventas($clienteId)->select('id')))
            ->update(['nombre' => DB::raw("case when nombre is null then null else 'Cliente eliminado' end"), 'telefono' => null, 'referencia' => null,
                'direccion' => DB::raw("case when direccion is null then null else '' end"), 'nota' => null]);
        Reserva::query()->whereIn('telefono', $suTelefono)->update(['nombre' => self::NOMBRE_ELIMINADO, 'telefono' => null, 'nota' => null]);
        GrupoEnFila::query()->whereIn('telefono', $suTelefono)->update(['nombre' => self::NOMBRE_ELIMINADO, 'telefono' => null]);
    }

    private static function ventas(int $clienteId): Builder
    {
        return DB::table('venta')->where('venta.tenant_id', Tenancy::actual())->where('cliente_id', $clienteId);
    }
}
