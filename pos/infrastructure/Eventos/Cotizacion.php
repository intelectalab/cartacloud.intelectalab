<?php

namespace Pos\Infrastructure\Eventos;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Pos\Domain\Eventos\EstadoDeCotizacion;
use Pos\Infrastructure\Costeo\Calendario;

/**
 * @property int $id
 * @property int $local_id
 * @property int $numero
 * @property string $codigo
 * @property int|null $cliente_id
 * @property string $cliente_nombre
 * @property string $tipo_evento
 * @property int $personas
 * @property CarbonImmutable $fecha_evento
 * @property int $duracion_horas
 * @property int|null $ambiente_id
 * @property string $vigente_hasta
 * @property int $total_cent
 * @property int|null $valor_venta_cent
 * @property int $costo_proyectado_cent
 * @property int|null $costo_real_cent
 * @property int|null $horas_personal_proyectadas
 * @property int|null $horas_personal_reales
 * @property string $estado
 * @property string|null $cancelada_motivo
 * @property CarbonImmutable $creada_en
 */
final class Cotizacion extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'cotizacion';

    protected $guarded = [];

    protected $casts = ['fecha_evento' => 'immutable_datetime', 'creada_en' => 'immutable_datetime'];

    /** @return HasMany<LineaDeCotizacion, $this> */
    public function lineas(): HasMany
    {
        return $this->hasMany(LineaDeCotizacion::class)->whereNull('retirada_en')->orderBy('id');
    }

    /** @return HasMany<CargoDeCotizacion, $this> */
    public function cargos(): HasMany
    {
        return $this->hasMany(CargoDeCotizacion::class)->whereNull('retirado_en')->orderBy('id');
    }

    /** @return HasMany<Adelanto, $this> */
    public function adelantos(): HasMany
    {
        return $this->hasMany(Adelanto::class)->orderBy('id');
    }

    public function estadoActual(): EstadoDeCotizacion
    {
        return EstadoDeCotizacion::actual($this->estado, $this->vigente_hasta, self::hoy());
    }

    public function diaDelEvento(): string
    {
        return $this->fecha_evento->setTimezone(Calendario::ZONA)->toDateString();
    }

    public function adelantadoCent(): int
    {
        return (int) $this->adelantos()->whereNull('anulado_en')->sum('monto_cent');
    }

    public static function hoy(): string
    {
        return now(Calendario::ZONA)->toDateString();
    }

    /**
     * @param  Builder<self>  $consulta
     * @return Builder<self>
     */
    public static function enEstado(Builder $consulta, EstadoDeCotizacion $estado): Builder
    {
        return match ($estado) {
            EstadoDeCotizacion::Enviada => $consulta->where('estado', 'enviada')->where('vigente_hasta', '>=', self::hoy()),
            EstadoDeCotizacion::Vencida => $consulta->where(fn (Builder $una) => $una->where('estado', 'vencida')
                ->orWhere(fn (Builder $otra) => $otra->where('estado', 'enviada')->where('vigente_hasta', '<', self::hoy()))),
            default => $consulta->where('estado', $estado->value),
        };
    }
}
