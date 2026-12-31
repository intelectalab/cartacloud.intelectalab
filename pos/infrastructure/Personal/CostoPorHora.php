<?php

namespace Pos\Infrastructure\Personal;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $usuario_id
 * @property int $costo_hora_cent
 * @property CarbonImmutable $vigente_desde
 */
final class CostoPorHora extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'costo_hora';

    protected $guarded = [];

    protected $casts = ['vigente_desde' => 'immutable_datetime'];
}
