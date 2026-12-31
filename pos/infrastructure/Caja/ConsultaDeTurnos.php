<?php

namespace Pos\Infrastructure\Caja;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Consulta;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Configuracion\Caja;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Permisos\Persona;

final class ConsultaDeTurnos
{
    /** @return Builder<TurnoDeCaja> */
    public function listado(): Builder
    {
        $persona = fn (string $columna): Builder => Persona::query()->select('nombre')->whereColumn('usuario.id', $columna);

        return TurnoDeCaja::query()->select('turno_caja.*')
            ->selectSub(Local::query()->select('nombre')->whereColumn('local.id', 'turno_caja.local_id'), 'local')
            ->selectSub(Caja::query()->select('nombre')->whereColumn('caja.id', 'turno_caja.caja_id'), 'caja')
            ->selectSub($persona('turno_caja.abierto_por'), 'abrio')
            ->selectSub($persona('turno_caja.cerrado_por'), 'cerro')
            ->selectSub($persona('autorizacion.autorizado_por')->join('autorizacion', 'autorizacion.tenant_id', 'usuario.tenant_id')
                ->whereColumn('autorizacion.id', 'turno_caja.autorizacion_id'), 'autorizo');
    }

    /** @return list<array<string, mixed>> */
    public function declaraciones(string $turnoId): array
    {
        $porForma = [];
        $detalles = $this->tabla('arqueo_detalle')->where('turno_id', $turnoId)->orderBy('forma_pago')
            ->selectRaw('numero, forma_pago, esperado_cent, declarado_cent, declarado_cent - esperado_cent as diferencia_cent')->get();
        foreach ($detalles as $detalle) {
            $linea = (array) $detalle;
            $porForma[$linea['numero']][] = array_diff_key($linea, ['numero' => true]);
        }

        return array_values($this->tabla('arqueo_declaracion')->where('turno_id', $turnoId)->orderBy('numero')
            ->leftJoin('usuario as declara', fn ($union) => $union->on('declara.tenant_id', 'arqueo_declaracion.tenant_id')->on('declara.id', 'arqueo_declaracion.declarado_por'))
            ->leftJoin('autorizacion', fn ($union) => $union->on('autorizacion.tenant_id', 'arqueo_declaracion.tenant_id')->on('autorizacion.id', 'arqueo_declaracion.autorizacion_id'))
            ->leftJoin('usuario as autoriza', fn ($union) => $union->on('autoriza.tenant_id', 'autorizacion.tenant_id')->on('autoriza.id', 'autorizacion.autorizado_por'))
            ->get(['arqueo_declaracion.numero', 'arqueo_declaracion.declarado_en', 'declara.nombre as declaro', 'autoriza.nombre as autorizo'])
            ->map(fn (object $fila): array => (array) $fila)
            ->map(fn (array $fila): array => [...$fila, 'por_forma' => $porForma[$fila['numero']] ?? []])->all());
    }

    /** @return list<array<string, mixed>> */
    public function movimientos(string $turnoId): array
    {
        return array_values($this->tabla('caja_movimiento')->where('turno_id', $turnoId)->orderBy('ocurrido_en')->orderBy('caja_movimiento.id')
            ->join('usuario', fn ($union) => $union->on('usuario.tenant_id', 'caja_movimiento.tenant_id')->on('usuario.id', 'caja_movimiento.usuario_id'))
            ->get(['caja_movimiento.id', 'caja_movimiento.tipo', 'caja_movimiento.monto_cent', 'caja_movimiento.causa', 'caja_movimiento.ocurrido_en', 'usuario.nombre as persona'])
            ->map(fn (object $fila): array => (array) $fila)->all());
    }

    /** @return list<array<string, mixed>> */
    public function cajas(?int $localId): array
    {
        return array_values($this->tabla('caja')->where('caja.activa', true)
            ->when($localId !== null, fn (Consulta $cajas) => $cajas->where('caja.local_id', $localId))
            ->join('local', fn ($union) => $union->on('local.tenant_id', 'caja.tenant_id')->on('local.id', 'caja.local_id'))
            ->leftJoin('turno_caja', fn ($union) => $union->on('turno_caja.tenant_id', 'caja.tenant_id')->on('turno_caja.caja_id', 'caja.id')->where('turno_caja.estado', 'abierto'))
            ->leftJoin('usuario', fn ($union) => $union->on('usuario.tenant_id', 'turno_caja.tenant_id')->on('usuario.id', 'turno_caja.abierto_por'))
            ->leftJoinLateral($this->tabla('dispositivo')->select(['nombre', 'ultimo_contacto', 'cola_pendiente', 'cola_informada_en'])->whereColumn('dispositivo.caja_id', 'caja.id')
                ->whereNull('revocado_en')->orderByDesc('registrado_en')->limit(1), 'equipo')
            ->orderBy('local.nombre')->orderBy('caja.nombre')->orderBy('caja.id')
            ->get(['caja.id', 'caja.nombre', 'caja.local_id', 'local.nombre as local', 'turno_caja.id as turno_id', 'turno_caja.abierto_en',
                'usuario.nombre as abrio', 'equipo.nombre as equipo', 'equipo.ultimo_contacto',
                'equipo.cola_pendiente as sin_subir', 'equipo.cola_informada_en as sin_subir_en'])
            ->map(fn (object $fila): array => (array) $fila)->all());
    }

    private function tabla(string $tabla): Consulta
    {
        return DB::table($tabla)->where("$tabla.tenant_id", Tenancy::actual());
    }
}
