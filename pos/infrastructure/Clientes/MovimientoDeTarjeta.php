<?php

namespace Pos\Infrastructure\Clientes;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tarjeta_id
 * @property string $tipo
 * @property int $monto_cent
 * @property bool $verificar
 * @property string|null $operacion_uuid
 * @property CarbonImmutable $creado_en
 */
final class MovimientoDeTarjeta extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'tarjeta_regalo_movimiento';

    protected $guarded = [];

    protected $casts = ['creado_en' => 'immutable_datetime'];
}
