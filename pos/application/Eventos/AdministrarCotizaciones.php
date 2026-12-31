<?php

namespace Pos\Application\Eventos;

use Carbon\CarbonImmutable;
use Closure;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Application\Carta\Maestros;
use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Eventos\CalculadoraDeCotizacion;
use Pos\Domain\Eventos\CargoCotizado;
use Pos\Domain\Eventos\EstadoDeCotizacion;
use Pos\Domain\Eventos\LineaCotizada;
use Pos\Infrastructure\Carta\Producto;
use Pos\Infrastructure\Clientes\Cliente;
use Pos\Infrastructure\Configuracion\Ambiente;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Configuracion\Personalizacion;
use Pos\Infrastructure\Costeo\TasaDelIgv;
use Pos\Infrastructure\Eventos\CargoDeCotizacion;
use Pos\Infrastructure\Eventos\Cotizacion;
use Pos\Infrastructure\Eventos\LineaDeCotizacion;
use Pos\Infrastructure\Eventos\PlatosDelEvento;

final readonly class AdministrarCotizaciones
{
    private const string PREFIJO_DE_FABRICA = 'COT';

    private const array DEL_ACUERDO = ['fecha_evento', 'duracion_horas', 'ambiente_id'];

    public function __construct(
        private PlatosDelEvento $platos,
        private TasaDelIgv $tasas,
        private AgendaDelEvento $agenda,
    ) {}

    /** @param  array<string, mixed>  $datos */
    public function crear(array $datos): Cotizacion
    {
        return DB::transaction(function () use ($datos): Cotizacion {
            $cotizacion = new Cotizacion([...$datos, 'creada_por' => PersonaActual::exigir()]);
            self::comprobar($cotizacion);
            Empresa::query()->whereKey(Tenancy::actual())->lock('for no key update')->firstOrFail();
            $cotizacion->numero = (int) Cotizacion::query()->max('numero') + 1;
            $prefijo = Personalizacion::de('documentos')['prefijo_cotizacion'] ?? self::PREFIJO_DE_FABRICA;
            $cotizacion->codigo = $prefijo.'-'.str_pad((string) $cotizacion->numero, 4, '0', STR_PAD_LEFT);
            $cotizacion->save();
            Maestros::anotar(AccionDeEventos::Crear, $cotizacion, ['codigo' => $cotizacion->codigo]);

            return $cotizacion->refresh();
        });
    }

    /** @param  array<string, mixed>  $datos */
    public function editar(int $id, array $datos): Cotizacion
    {
        return $this->cambiar($id, function (Cotizacion $cotizacion) use ($datos): array {
            $cotizacion->fill($datos);
            $campos = array_keys($cotizacion->getDirty());
            $confirmada = $cotizacion->estado === EstadoDeCotizacion::Confirmada->value;
            if ($campos !== [] && $cotizacion->estado !== EstadoDeCotizacion::Borrador->value && ! ($confirmada && array_diff($campos, self::DEL_ACUERDO) === [])) {
                throw ErrorDeEventos::NoEditable->problema();
            }
            self::comprobar($cotizacion);
            $cotizacion->save();
            if ($confirmada && $campos !== []) {
                $this->agenda->mover($cotizacion);
            }

            return ['campos' => $campos];
        }, soloBorrador: false);
    }

    /** @param  array<string, mixed>  $datos */
    public function agregarLinea(int $id, array $datos): Cotizacion
    {
        return $this->cambiar($id, function (Cotizacion $cotizacion) use ($datos): array {
            $linea = new LineaDeCotizacion([...$datos, 'cotizacion_id' => $cotizacion->id, 'costo_unit_mc' => $datos['costo_unit_mc'] ?? 0, 'sin_costo' => ! isset($datos['costo_unit_mc'])]);
            if ($linea->producto_id !== null) {
                $plato = Producto::query()->where('activo', true)->find($linea->producto_id) ?? throw Problema::de(CodigoDeError::RelacionInvalida);
                $linea->fill(['descripcion' => $plato->nombre, 'afectacion_igv' => $plato->getAttribute('afectacion_igv')]);
            } elseif (trim($linea->descripcion ?? '') === '') {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['descripcion' => 'Elige un plato de la carta o escribe el plato especial.']);
            }
            $linea->save();

            return ['agregar' => 'plato', 'linea_id' => $linea->id];
        });
    }

    /** @param  array<string, mixed>  $datos */
    public function editarLinea(int $id, int $lineaId, array $datos): Cotizacion
    {
        return $this->cambiar($id, function (Cotizacion $cotizacion) use ($lineaId, $datos): array {
            $linea = $cotizacion->lineas()->findOrFail($lineaId);
            if ($linea->producto_id !== null) {
                unset($datos['descripcion'], $datos['costo_unit_mc']);
            } elseif (array_key_exists('costo_unit_mc', $datos)) {
                $datos = [...$datos, 'sin_costo' => $datos['costo_unit_mc'] === null, 'costo_unit_mc' => $datos['costo_unit_mc'] ?? 0];
            }
            $linea->update($datos);

            return ['editar' => 'plato', 'linea_id' => $lineaId];
        });
    }

    public function retirarLinea(int $id, int $lineaId): Cotizacion
    {
        return $this->cambiar($id, function (Cotizacion $cotizacion) use ($lineaId): array {
            $cotizacion->lineas()->findOrFail($lineaId);
            LineaDeCotizacion::query()->whereKey($lineaId)->update(['retirada_en' => DB::raw('now()')]);

            return ['retirar' => 'plato', 'linea_id' => $lineaId];
        });
    }

    /** @param  array<string, mixed>  $datos */
    public function agregarCargo(int $id, array $datos): Cotizacion
    {
        return $this->cambiar($id, function (Cotizacion $cotizacion) use ($datos): array {
            $cargo = CargoDeCotizacion::query()->create([...$datos, 'cotizacion_id' => $cotizacion->id]);

            return ['agregar' => 'cargo', 'cargo_id' => $cargo->id];
        });
    }

    /** @param  array<string, mixed>  $datos */
    public function editarCargo(int $id, int $cargoId, array $datos): Cotizacion
    {
        return $this->cambiar($id, function (Cotizacion $cotizacion) use ($cargoId, $datos): array {
            $cotizacion->cargos()->findOrFail($cargoId)->update($datos);

            return ['editar' => 'cargo', 'cargo_id' => $cargoId];
        });
    }

    public function retirarCargo(int $id, int $cargoId): Cotizacion
    {
        return $this->cambiar($id, function (Cotizacion $cotizacion) use ($cargoId): array {
            $cotizacion->cargos()->findOrFail($cargoId);
            CargoDeCotizacion::query()->whereKey($cargoId)->update(['retirado_en' => DB::raw('now()')]);

            return ['retirar' => 'cargo', 'cargo_id' => $cargoId];
        });
    }

    public function recalcular(Cotizacion $cotizacion): void
    {
        $costos = $this->platos->costos($cotizacion->local_id);
        $lineas = $cotizacion->lineas()->get();
        foreach ($lineas->whereNotNull('producto_id') as $linea) {
            $costo = $costos[$linea->producto_id] ?? null;
            $linea->update([
                'receta_version_id' => $costo['version'] ?? null,
                'costo_unit_mc' => $costo['costo_mc'] ?? 0,
                'sin_costo' => ($costo['costo_mc'] ?? null) === null,
            ]);
        }
        $calculo = CalculadoraDeCotizacion::calcular(
            array_values($lineas->map(fn (LineaDeCotizacion $una): LineaCotizada => new LineaCotizada($una->precio_unit_cent, $una->cantidad_mil, $una->afectacion_igv, $una->sin_costo ? null : $una->costo_unit_mc))->all()),
            array_values($cotizacion->cargos()->get()->map(fn (CargoDeCotizacion $uno): CargoCotizado => new CargoCotizado($uno->monto_cent, $uno->costo_cent))->all()),
            $this->tasas->vigente($cotizacion->diaDelEvento()),
        );
        $cotizacion->update(['total_cent' => $calculo->totalCent, 'valor_venta_cent' => $calculo->valorVentaCent, 'costo_proyectado_cent' => $calculo->costoCent]);
    }

    /** @param  Closure(Cotizacion): array<string, mixed>  $cambio */
    private function cambiar(int $id, Closure $cambio, bool $soloBorrador = true): Cotizacion
    {
        return DB::transaction(function () use ($id, $cambio, $soloBorrador): Cotizacion {
            $cotizacion = Cotizacion::query()->lockForUpdate()->findOrFail($id);
            $esBorrador = $cotizacion->estado === EstadoDeCotizacion::Borrador->value;
            if ($soloBorrador && ! $esBorrador) {
                throw ErrorDeEventos::NoEditable->problema();
            }
            $detalle = $cambio($cotizacion);
            if ($esBorrador) {
                $this->recalcular($cotizacion);
            }
            Maestros::anotar(AccionDeEventos::Editar, $cotizacion, $detalle);

            return $cotizacion;
        });
    }

    private static function comprobar(Cotizacion $cotizacion): void
    {
        $evento = $cotizacion->diaDelEvento();
        $motivo = match (true) {
            $cotizacion->isDirty('fecha_evento') && $cotizacion->fecha_evento->lessThan(CarbonImmutable::now()) => ['fecha_evento' => 'Elige una fecha futura.'],
            $cotizacion->isDirty('vigente_hasta') && $cotizacion->vigente_hasta < Cotizacion::hoy() => ['vigente_hasta' => 'Elige hoy o una fecha posterior.'],
            $cotizacion->isDirty(['vigente_hasta', 'fecha_evento']) && $cotizacion->estado !== EstadoDeCotizacion::Confirmada->value && $cotizacion->vigente_hasta > $evento => ['vigente_hasta' => 'La oferta no puede durar más que la fecha del evento.'],
            default => null,
        };
        if ($motivo !== null) {
            throw Problema::de(CodigoDeError::DatosInvalidos, $motivo);
        }
        if ($cotizacion->isDirty('ambiente_id') && $cotizacion->ambiente_id !== null
            && Ambiente::query()->where('local_id', $cotizacion->local_id)->where('activo', true)->whereKey($cotizacion->ambiente_id)->doesntExist()) {
            throw Problema::de(CodigoDeError::RelacionInvalida);
        }
        if ($cotizacion->isDirty('cliente_id') && $cotizacion->cliente_id !== null
            && Cliente::query()->whereNull('anonimizado_en')->whereKey($cotizacion->cliente_id)->lockForUpdate()->doesntExist()) {
            throw Problema::de(CodigoDeError::RelacionInvalida);
        }
    }

    public static function saldoCent(Cotizacion $cotizacion): int
    {
        return EnteroExacto::sumar($cotizacion->total_cent, -$cotizacion->adelantadoCent());
    }
}
