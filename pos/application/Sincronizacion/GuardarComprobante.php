<?php

namespace Pos\Application\Sincronizacion;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Pos\Domain\Calculo\AfectacionIgv;
use Pos\Domain\Sincronizacion\MotivoDeRechazo;
use Pos\Infrastructure\Comprobantes\Comprobante;
use Pos\Infrastructure\Dispositivos\SeriesDeCaja;
use Pos\Infrastructure\Sincronizacion\BandejaDeRevision;
use Pos\Infrastructure\Sincronizacion\ComprobanteRecibido;
use Pos\Infrastructure\Sincronizacion\TipoDeRevision;
use Pos\Infrastructure\Sincronizacion\VentaRecibida;

final readonly class GuardarComprobante implements Manejador
{
    private const array TOTALES = [
        'total_gravado_cent', 'total_exonerado_cent', 'total_inafecto_cent', 'total_igv_cent', 'total_icbper_cent', 'total_recargo_cent',
    ];

    public function __construct(private SeriesDeCaja $series, private NumeracionDelEquipo $numeracion) {}

    public function guardar(OperacionDelEquipo $operacion): array
    {
        $datos = self::leer($operacion);
        $equipo = $operacion->dispositivo;
        if ($datos['tipo'] === '01' && preg_match('/\A\d{11}\z/', $datos['cliente']['num_doc']) !== 1) {
            throw OperacionRechazada::porDatos(['cliente.num_doc' => 'Una factura necesita el RUC del cliente, de 11 cifras.']);
        }
        $serie = $this->numeracion->serie($operacion, $datos['tipo'], null, $datos);
        $venta = VentaRecibida::query()->whereKey($datos['venta_id'])->where('caja_id', $equipo->caja_id)->first()
            ?? throw new OperacionRechazada(MotivoDeRechazo::VentaNoEncontrada);
        $reemplazado = self::reemplazado($datos, $venta);

        $cliente = $datos['cliente'] ?? [];
        ComprobanteRecibido::query()->create([
            'id' => $datos['comprobante_id'], 'local_id' => $equipo->local_id, 'venta_id' => $venta->id, 'dia_operativo' => $venta->dia_operativo,
            'serie_id' => $serie->id, 'tipo' => $serie->tipo, 'serie' => $serie->serie, 'correlativo' => $datos['correlativo'], 'emitido_en' => $datos['emitido_en'],
            'cliente_tipo_doc' => $cliente['tipo_doc'] ?? null, 'cliente_num_doc' => $cliente['num_doc'] ?? null,
            'cliente_nombre' => $cliente['nombre'] ?? null, 'cliente_direccion' => $cliente['direccion'] ?? null,
            ...array_map(fn (?int $importe): int => $importe ?? 0, array_intersect_key($datos, array_flip(self::TOTALES))),
            'importe_total_cent' => $datos['importe_total_cent'], 'regimen_igv' => $datos['regimen_igv'], 'dispositivo_id' => $equipo->id,
            'reemplaza_a' => $reemplazado?->id,
        ]);
        $this->guardarDetalle($datos['comprobante_id'], $datos['detalle']);
        $this->numeracion->revisar($equipo->local_id, $serie, $datos['comprobante_id'], $datos['correlativo']);
        $reemplazado === null
            ? $this->revisar($equipo->local_id, $venta, $datos)
            : $this->compararConElReemplazado($equipo->local_id, $reemplazado, $datos);
        $this->series->avanzar($serie, $datos['correlativo']);

        return ['comprobante_id' => $datos['comprobante_id'], 'estado' => 'emitido'];
    }

    /** @param  array<string, mixed>  $datos */
    private function revisar(int $localId, VentaRecibida $venta, array $datos): void
    {
        $mismaHora = $venta->cobrada_en !== null && CarbonImmutable::parse($venta->cobrada_en)->equalTo(CarbonImmutable::parse($datos['emitido_en']));
        if (! $mismaHora) {
            BandejaDeRevision::anotar(TipoDeRevision::CalculoDifiere, $localId, 'comprobante', $datos['comprobante_id'], ['diferencias' => ['emitido_en']]);
        }
        $this->compararConLaVenta($localId, $venta);
    }

    /** @param  array<string, mixed>  $datos */
    private function compararConElReemplazado(int $localId, Comprobante $reemplazado, array $datos): void
    {
        if ($datos['importe_total_cent'] !== $reemplazado->importe_total_cent) {
            BandejaDeRevision::anotar(TipoDeRevision::CalculoDifiere, $localId, 'comprobante', $datos['comprobante_id'], [
                'diferencias' => ['importe_total'], 'esperado_cent' => $reemplazado->importe_total_cent, 'emitido_cent' => $datos['importe_total_cent'],
            ]);
        }
    }

    /** @param  array<string, mixed>  $datos */
    private static function reemplazado(array $datos, VentaRecibida $venta): ?Comprobante
    {
        if (($datos['reemplaza_a'] ?? null) === null) {
            return null;
        }
        $boleta = Comprobante::query()->whereKey($datos['reemplaza_a'])->where('venta_id', $venta->id)->where('tipo', Comprobante::BOLETA)->first();

        return $datos['tipo'] === Comprobante::FACTURA && $boleta?->notas()->exists() ? $boleta
            : throw new OperacionRechazada(MotivoDeRechazo::ComprobanteNoEncontrado);
    }

    private function compararConLaVenta(int $localId, VentaRecibida $venta): void
    {
        $emitidoCent = (int) ComprobanteRecibido::query()->where('venta_id', $venta->id)->whereIn('tipo', ['01', '03'])->whereNull('reemplaza_a')->sum('importe_total_cent');
        BandejaDeRevision::resolver(TipoDeRevision::CalculoDifiere, 'comprobantes_de_venta', $venta->id);
        if ($emitidoCent !== $venta->total_cent) {
            BandejaDeRevision::anotar(TipoDeRevision::CalculoDifiere, $localId, 'comprobantes_de_venta', $venta->id, [
                'diferencias' => ['importe_total'], 'esperado_cent' => $venta->total_cent, 'emitido_cent' => $emitidoCent,
            ]);
        }
    }

    /** @param  list<array<string, mixed>>  $lineas */
    private function guardarDetalle(string $comprobanteId, array $lineas): void
    {
        DB::table('comprobante_detalle')->insert(array_map(fn (array $linea, int $posicion): array => [
            'tenant_id' => Tenancy::actual(), 'comprobante_id' => $comprobanteId, 'orden' => $posicion + 1, 'descripcion' => $linea['descripcion'],
            'cantidad_mil' => $linea['cantidad_mil'], 'unidad' => $linea['unidad'] ?? 'NIU', 'precio_unit_cent' => $linea['precio_unit_cent'],
            'valor_venta_cent' => $linea['valor_venta_cent'], 'igv_cent' => $linea['igv_cent'], 'tasa_bp' => $linea['tasa_bp'],
            'afectacion_igv' => $linea['afectacion_igv'], 'es_recargo_consumo' => (bool) ($linea['es_recargo_consumo'] ?? false),
            'icbper_bolsas' => $linea['icbper_bolsas'] ?? null,
        ], $lineas, array_keys($lineas)));
    }

    /** @return array<string, mixed> */
    private static function leer(OperacionDelEquipo $operacion): array
    {
        return $operacion->validate([
            'comprobante_id' => ['required', 'uuid'],
            'venta_id' => ['required', 'uuid'],
            'reemplaza_a' => ['nullable', 'uuid'],
            'tipo' => ['required', 'string', Rule::in(['01', '03'])],
            'serie' => ['required', 'string', 'regex:/\A[A-Z0-9]{4}\z/'],
            'correlativo' => ['required', 'integer:strict', 'min:1', 'max:99999999'],
            'emitido_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'regimen_igv' => ['required', Rule::in(['general', 'restaurante_mype'])],
            'cliente' => ['nullable', 'required_if:tipo,01', 'array'],
            'cliente.tipo_doc' => ['nullable', 'required_if:tipo,01', 'string', 'max:2'],
            'cliente.num_doc' => ['nullable', 'required_if:tipo,01', 'string', 'max:15'],
            'cliente.nombre' => ['nullable', 'required_if:tipo,01', 'string', 'max:200'],
            'cliente.direccion' => ['nullable', 'string', 'max:300'],
            'total_gravado_cent' => ['nullable', 'integer:strict', 'min:0', 'max:100000000000'],
            'total_exonerado_cent' => ['nullable', 'integer:strict', 'min:0', 'max:100000000000'],
            'total_inafecto_cent' => ['nullable', 'integer:strict', 'min:0', 'max:100000000000'],
            'total_igv_cent' => ['nullable', 'integer:strict', 'min:0', 'max:100000000000'],
            'total_icbper_cent' => ['nullable', 'integer:strict', 'min:0', 'max:100000000000'],
            'total_recargo_cent' => ['nullable', 'integer:strict', 'min:0', 'max:100000000000'],
            'importe_total_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'detalle' => ['required', 'list', 'min:1', 'max:300'],
            'detalle.*.descripcion' => ['required', 'string', 'max:500'],
            'detalle.*.cantidad_mil' => ['required', 'integer:strict', 'min:1', 'max:1000000000'],
            'detalle.*.unidad' => ['nullable', 'string', 'max:3'],
            'detalle.*.precio_unit_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'detalle.*.valor_venta_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'detalle.*.igv_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'detalle.*.tasa_bp' => ['required', 'integer:strict', 'min:0', 'max:10000'],
            'detalle.*.afectacion_igv' => ['required', 'string', Rule::enum(AfectacionIgv::class)],
            'detalle.*.es_recargo_consumo' => ['nullable', 'boolean'],
            'detalle.*.icbper_bolsas' => ['nullable', 'integer:strict', 'min:0', 'max:1000'],
        ]);
    }
}
