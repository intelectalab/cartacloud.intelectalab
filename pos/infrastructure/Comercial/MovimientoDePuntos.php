<?php

namespace Pos\Infrastructure\Comercial;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $cliente_id
 * @property string|null $venta_id
 * @property int $puntos
 * @property string $motivo
 * @property int|null $monto_cent
 * @property string|null $nota
 * @property CarbonImmutable $creado_en
 */
final class MovimientoDePuntos extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'punto_movimiento';

    protected $guarded = [];

    protected $casts = ['lineas' => 'array', 'creado_en' => 'immutable_datetime'];
}
