<?php

namespace Pos\Application\Sincronizacion;

use Core\Audit\Bitacora;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Pos\Domain\Costeo\CosteoDeMerma;
use Pos\Domain\Costeo\TipoDeMovimientoDeStock;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Sincronizacion\MotivoDeRechazo;
use Pos\Infrastructure\Costeo\MermaRegistrada;
use Pos\Infrastructure\Costeo\Origen;
use Pos\Infrastructure\Sincronizacion\DescargaDeInsumos;
use Pos\Infrastructure\Sincronizacion\LineaRecibida;
use Pos\Infrastructure\Sincronizacion\VentaRecibida;

final readonly class GuardarAnulacionDeItem implements Manejador
{
    public function __construct(private TurnosDelEquipo $turnos, private DescargaDeInsumos $insumos) {}

    public function guardar(OperacionDelEquipo $operacion): array
    {
        $datos = $operacion->validate([
            'anulacion_id' => ['required', 'uuid'],
            'venta_id' => ['required', 'uuid'],
            'linea_id' => ['required', 'uuid'],
            'cantidad_mil' => ['required', 'integer:strict', 'min:1', 'max:1000000000'],
            'despues_de_enviar' => ['required', 'boolean'],
            'ya_preparado' => ['nullable', 'boolean'],
            'causa' => ['required', Rule::in(['error_comanda', 'cliente_cambio', 'demora', 'calidad', 'otro'])],
            'causa_texto' => ['nullable', 'required_if:causa,otro', 'string', 'max:200'],
            'autorizacion_id' => ['nullable', 'required_if_accepted:despues_de_enviar', 'uuid'],
            'ocurrido_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
        ]);
        $localId = $operacion->dispositivo->local_id;
        $venta = VentaRecibida::query()->whereKey($datos['venta_id'])->where('local_id', $localId)->first()
            ?? throw new OperacionRechazada(MotivoDeRechazo::VentaNoEncontrada);
        $linea = LineaRecibida::query()->whereKey($datos['linea_id'])->where('venta_id', $venta->id)->first()
            ?? throw OperacionRechazada::porDatos(['linea_id' => 'El plato no está en esa venta.']);
        $preparado = (bool) ($datos['ya_preparado'] ?? false);
        DB::table('item_anulacion')->insert([
            'id' => $datos['anulacion_id'], 'tenant_id' => Tenancy::actual(), 'local_id' => $localId, 'venta_detalle_id' => $linea->id,
            'cantidad_mil' => $datos['cantidad_mil'], 'despues_de_enviar' => (bool) $datos['despues_de_enviar'], 'causa' => $datos['causa'],
            'causa_texto' => $datos['causa_texto'] ?? null, 'anulado_por' => $operacion->personaId(), 'autorizacion_id' => $datos['autorizacion_id'] ?? null,
            'genera_merma' => $preparado, 'ocurrido_en' => $datos['ocurrido_en'],
        ]);
        if ($preparado) {
            $this->guardarMerma($operacion, $venta, $linea, $datos);
        }
        if ($datos['despues_de_enviar']) {
            $this->turnos->revisarPermiso($operacion, Capacidad::ItemAnularEnviado, 'item_anulacion', $datos['anulacion_id'], $datos['autorizacion_id']);
        }
        Bitacora::registrar(AccionDeSincronizacion::AnularItem, 'venta', $venta->id, [
            'linea_id' => $linea->id, 'cantidad_mil' => $datos['cantidad_mil'], 'causa' => $datos['causa'], 'autorizacion_id' => $datos['autorizacion_id'] ?? null,
        ], $localId);

        return ['anulacion_id' => $datos['anulacion_id']];
    }

    /** @param  array<string, mixed>  $datos */
    private function guardarMerma(OperacionDelEquipo $operacion, VentaRecibida $venta, LineaRecibida $linea, array $datos): void
    {
        $recetas = $this->insumos->recetasDe($venta->local_id, $linea->producto_id === null ? [] : [$linea->producto_id], $datos['ocurrido_en']);
        $mermaId = (string) Str::uuid();
        MermaRegistrada::query()->create([
            'id' => $mermaId, 'local_id' => $venta->local_id, 'clase' => 'servicio', 'producto_id' => $linea->producto_id,
            'cantidad_mil' => $datos['cantidad_mil'],
            'costo_cent' => CosteoDeMerma::deServicio($datos['cantidad_mil'], $recetas->costoUnitMc($linea->producto_id), $datos['anulacion_id']),
            'causa' => $datos['causa'], 'causa_texto' => $datos['causa_texto'] ?? null, 'item_anulacion_id' => $datos['anulacion_id'],
            'registrado_por' => $operacion->personaId(), 'ocurrido_en' => $datos['ocurrido_en'],
        ]);
        $this->insumos->descontar(
            $venta->local_id, $recetas, [['producto_id' => $linea->producto_id, 'cantidad_mil' => $datos['cantidad_mil']]],
            TipoDeMovimientoDeStock::Merma, new Origen('merma', $mermaId), $venta->dia_operativo,
        );
    }
}
