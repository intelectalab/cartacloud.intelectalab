<?php

namespace Pos\Infrastructure\Carta;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $lista_precio_id
 * @property int $producto_id
 * @property int $precio_cent
 * @property CarbonImmutable $vigente_desde
 * @property string|null $anulado_en
 */
final class Precio extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'precio';

    protected $guarded = [];

    protected $casts = ['vigente_desde' => 'immutable_datetime'];
}
