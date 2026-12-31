<?php

namespace Pos\Infrastructure\Eventos;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $cotizacion_id
 * @property int $monto_cent
 * @property string $forma
 * @property string|null $comprobante
 * @property CarbonImmutable $registrado_en
 * @property string|null $anulado_en
 */
final class Adelanto extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'cotizacion_adelanto';

    protected $guarded = [];

    protected $casts = ['registrado_en' => 'immutable_datetime'];
}
