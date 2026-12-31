<?php

namespace Pos\Infrastructure\Carta;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $local_id
 * @property int $producto_id
 * @property CarbonImmutable $desde
 * @property string|null $hasta
 */
final class Agotado extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'agotado';

    protected $guarded = [];

    protected $casts = ['desde' => 'immutable_datetime'];
}
