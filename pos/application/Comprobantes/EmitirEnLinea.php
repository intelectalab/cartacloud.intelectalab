<?php

namespace Pos\Application\Comprobantes;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Domain\Caja\EstadoDelTurno;
use Pos\Domain\Calculo\AfectacionIgv;
use Pos\Domain\Comprobantes\DevolucionInvalida;
use Pos\Domain\Comprobantes\EstadoDelComprobante;
use Pos\Domain\Comprobantes\MotivoDeNota;
use Pos\Infrastructure\Caja\TurnoDeCaja;
use Pos\Infrastructure\Comprobantes\Baja;
use Pos\Infrastructure\Comprobantes\Comprobante;
use Pos\Infrastructure\Comprobantes\Detalle;
use Pos\Infrastructure\Comprobantes\SeriesDelPanel;
use Pos\Infrastructure\Comprobantes\VentaPorEmitir;
use Pos\Infrastructure\Configuracion\Caja;
use Pos\Infrastructure\Configuracion\TasasDeLaEmpresa;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Dispositivos\Serie;
use Pos\Infrastructure\Reloj;
use Pos\Infrastructure\Sincronizacion\VentaRecibida;

final readonly class EmitirEnLinea
{
    /** @param  array{tipo_doc: string, num_doc: string, nombre: string, direccion?: string|null}|null  $cliente */
    public function deVenta(int $localId, string $ventaId, string $tipo, ?array $cliente): Comprobante
    {
        return DB::transaction(function () use ($localId, $ventaId, $tipo, $cliente): Comprobante {
            $venta = self::bloquearVenta($ventaId, $localId);
            if ($venta->estado !== 'cobrada' || $venta->cobrada_en === null) {
                throw ErrorDeComprobantes::VentaSinCobrar->problema();
            }
            $existente = self::vigenteDe($venta->id);
            if ($existente !== null) {
                throw ErrorDeComprobantes::YaEmitido->problema(['comprobante' => FichaDeComprobante::de($existente)]);
            }
            $contenido = VentaPorEmitir::leer($venta);
            if ($contenido['detalle'] === []) {
                throw ErrorDeComprobantes::VentaSinImporte->problema();
            }
            if ($contenido['totales']['importe_total_cent'] !== $venta->total_cent) {
                throw ErrorDeComprobantes::NoCuadra->problema();
            }
            $cajaId = $venta->caja_id ?? Caja::query()->where('local_id', $localId)->where('activa', true)->orderBy('id')->value('id')
                ?? throw ErrorDeComprobantes::SinCaja->problema();
            $comprobante = self::numerar((int) $cajaId, $tipo, null, $venta->cobrada_en, fn (array $numero): Comprobante => EscribirComprobante::guardar([
                'local_id' => $localId, 'venta_id' => $venta->id, 'dia_operativo' => $venta->dia_operativo, 'tipo' => $tipo,
                ...self::datosDelCliente($cliente), ...$contenido['totales'], ...$numero,
            ], $contenido['detalle']));
            Bitacora::registrar(AccionDeComprobantes::Emitir, 'comprobante', $comprobante->id, ['numero' => $comprobante->numero()], $localId);

            return $comprobante;
        });
    }

    public function nota(string $comprobanteId, NuevaNota $nueva): Comprobante
    {
        return DB::transaction(function () use ($comprobanteId, $nueva): Comprobante {
            $original = self::bloquear($comprobanteId);
            $nota = $this->notaDe($original, $nueva);
            Bitacora::registrar(AccionDeComprobantes::EmitirNota, 'comprobante', $nota->id, [
                'numero' => $nota->numero(), 'sobre' => $original->numero(), 'motivo' => $nueva->motivo,
            ], $original->local_id);

            return $nota;
        });
    }

    /**
     * @param  array{ruc: string, razon_social: string, direccion?: string|null}  $cliente
     * @return array{Comprobante, Comprobante}
     */
    public function cambiarAFactura(string $ventaId, ?string $boletaId, array $cliente): array
    {
        return DB::transaction(function () use ($ventaId, $boletaId, $cliente): array {
            $venta = self::bloquearVenta($ventaId);
            $boleta = self::boletaPorCambiar($venta, $boletaId);
            $turno = $venta->turno_id === null ? null : TurnoDeCaja::query()->find($venta->turno_id);
            if ($turno === null || $turno->estado !== EstadoDelTurno::Abierto) {
                throw ErrorDeComprobantes::TurnoCerrado->problema();
            }
            self::exigirMismaTasa($boleta);
            $nota = $this->notaDe($boleta, new NuevaNota(MotivoDeNota::Anulacion->value, 'Cambio de boleta a factura'));
            $detalle = $boleta->lineas()->map(fn (Detalle $linea): array => $linea->only([
                'descripcion', 'cantidad_mil', 'unidad', 'precio_unit_cent', 'valor_venta_cent', 'igv_cent', 'tasa_bp', 'afectacion_igv', 'es_recargo_consumo', 'icbper_bolsas',
            ]))->all();
            $factura = self::numerar(self::cajaDe($boleta), Comprobante::FACTURA, null, Reloj::ahora(), fn (array $numero): Comprobante => EscribirComprobante::guardar([
                ...$boleta->only([
                    'local_id', 'venta_id', 'dia_operativo', 'regimen_igv', 'total_gravado_cent', 'total_exonerado_cent', 'total_inafecto_cent',
                    'total_igv_cent', 'total_icbper_cent', 'total_recargo_cent', 'importe_total_cent',
                ]),
                'tipo' => Comprobante::FACTURA, 'reemplaza_a' => $boleta->id,
                ...self::datosDelCliente(['tipo_doc' => '6', 'num_doc' => $cliente['ruc'], 'nombre' => $cliente['razon_social'], 'direccion' => $cliente['direccion'] ?? null]),
                ...$numero,
            ], array_values($detalle)));
            Bitacora::registrar(AccionDeComprobantes::CambiarAFactura, 'comprobante', $factura->id, [
                'boleta' => $boleta->numero(), 'nota' => $nota->numero(), 'factura' => $factura->numero(),
            ], $boleta->local_id);

            return [$nota, $factura];
        });
    }

    public static function bloquear(string $comprobanteId): Comprobante
    {
        return Comprobante::query()->lockForUpdate()->findOrFail($comprobanteId);
    }

    public static function exigirQueValga(Comprobante $comprobante): void
    {
        if (! $comprobante->estado->vale()) {
            throw ErrorDeComprobantes::NoVale->problema();
        }
        if (Baja::vigenteDe($comprobante->id) !== null) {
            throw ErrorDeComprobantes::BajaPedida->problema();
        }
    }

    private function notaDe(Comprobante $original, NuevaNota $nueva): Comprobante
    {
        if ($original->esNota()) {
            throw Problema::de(CodigoDeError::NoEncontrado);
        }
        self::exigirQueValga($original);
        $igual = self::notaIgual($original, $nueva);
        if ($igual !== null) {
            throw ErrorDeComprobantes::NotaYaEmitida->problema(['comprobante' => FichaDeComprobante::de($igual)]);
        }
        try {
            $devolucion = EscribirComprobante::devolucion($original, $nueva->cantidades);
        } catch (DevolucionInvalida) {
            $ultima = $original->notas()->orderByDesc('emitido_en')->first();
            throw $nueva->cantidades === [] && $ultima !== null
                ? ErrorDeComprobantes::NotaYaEmitida->problema(['comprobante' => FichaDeComprobante::de($ultima)])
                : Problema::de(CodigoDeError::DatosInvalidos, ['lineas' => 'Elige cantidades que todavía no se hayan devuelto.']);
        }

        return self::numerar(self::cajaDe($original), Comprobante::NOTA_DE_CREDITO, $original->tipo, Reloj::ahora(), fn (array $numero): Comprobante => EscribirComprobante::nota(
            $original, $devolucion, ['motivo_codigo' => $nueva->motivoCodigo, 'motivo_nota' => $nueva->motivo, ...$numero],
        ));
    }

    private static function notaIgual(Comprobante $original, NuevaNota $nueva): ?Comprobante
    {
        if ($nueva->cantidades === []) {
            return null;
        }
        $pedido = $nueva->cantidades;
        ksort($pedido);

        return $original->notas()->where('motivo_codigo', $nueva->motivoCodigo)->get()->first(function (Comprobante $nota) use ($pedido): bool {
            $devuelto = $nota->lineas()->whereNotNull('origen_orden')->pluck('cantidad_mil', 'origen_orden')->all();
            ksort($devuelto);

            return $devuelto === $pedido;
        });
    }

    private static function boletaPorCambiar(VentaRecibida $venta, ?string $boletaId): Comprobante
    {
        if ($venta->estado !== 'cobrada') {
            throw ErrorDeComprobantes::VentaSinCobrar->problema();
        }
        $vigentes = Comprobante::query()->where('venta_id', $venta->id)->whereIn('estado', EstadoDelComprobante::vigentes())->lockForUpdate()->get();
        $boletas = $vigentes->filter(fn (Comprobante $uno): bool => $uno->tipo === Comprobante::BOLETA && ($boletaId === null || $uno->id === $boletaId)
            && $vigentes->doesntContain(fn (Comprobante $otro): bool => $otro->modifica_id === $uno->id));
        if ($boletas->count() > 1) {
            throw ErrorDeComprobantes::VariasBoletas->problema();
        }
        $factura = $vigentes->firstWhere('tipo', Comprobante::FACTURA);

        return $boletas->first() ?? throw ($factura === null
            ? ErrorDeComprobantes::SinBoleta->problema()
            : ErrorDeComprobantes::YaTieneFactura->problema(['comprobante' => FichaDeComprobante::de($factura)]));
    }

    private static function exigirMismaTasa(Comprobante $boleta): void
    {
        $tasa = TasasDeLaEmpresa::en(Calendario::hoy())['igv_tasa_bp'];
        $gravadas = $boleta->lineas()->where('afectacion_igv', AfectacionIgv::Gravada->value);
        if ($gravadas->contains(fn (Detalle $linea): bool => $linea->tasa_bp !== $tasa)) {
            throw ErrorDeComprobantes::OtraTasa->problema();
        }
    }

    private static function vigenteDe(string $ventaId): ?Comprobante
    {
        return Comprobante::query()->where('venta_id', $ventaId)->whereIn('tipo', [Comprobante::FACTURA, Comprobante::BOLETA])
            ->whereIn('estado', EstadoDelComprobante::vigentes())->orderByDesc('emitido_en')->get()
            ->first(fn (Comprobante $uno): bool => (int) $uno->notas()->sum('importe_total_cent') < $uno->importe_total_cent);
    }

    private static function bloquearVenta(string $ventaId, ?int $localId = null): VentaRecibida
    {
        return VentaRecibida::query()->whereKey($ventaId)->when($localId !== null, fn ($filas) => $filas->where('local_id', $localId))->lockForUpdate()->first()
            ?? throw Problema::de($localId === null ? CodigoDeError::NoEncontrado : CodigoDeError::RelacionInvalida);
    }

    private static function cajaDe(Comprobante $comprobante): int
    {
        return Serie::query()->findOrFail($comprobante->serie_id)->caja_id;
    }

    /** @param  callable(array<string, mixed>): Comprobante  $guardar */
    private static function numerar(int $cajaId, string $tipo, ?string $modificaTipo, string $emitidoEn, callable $guardar): Comprobante
    {
        [$serie, $correlativo] = SeriesDelPanel::siguiente($cajaId, $tipo, $modificaTipo, $emitidoEn);

        return $guardar([
            'id' => (string) Str::uuid(), 'serie_id' => $serie->id, 'serie' => $serie->serie, 'correlativo' => $correlativo,
            'emitido_en' => $emitidoEn, 'emitido_por' => PersonaActual::exigir(), 'estado' => EstadoDelComprobante::Emitido,
        ]);
    }

    /**
     * @param  array{tipo_doc: string, num_doc: string, nombre: string, direccion?: string|null}|null  $cliente
     * @return array<string, string|null>
     */
    private static function datosDelCliente(?array $cliente): array
    {
        return [
            'cliente_tipo_doc' => $cliente['tipo_doc'] ?? null, 'cliente_num_doc' => $cliente['num_doc'] ?? null,
            'cliente_nombre' => $cliente['nombre'] ?? null, 'cliente_direccion' => $cliente['direccion'] ?? null,
        ];
    }
}
