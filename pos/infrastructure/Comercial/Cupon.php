<?php

namespace Pos\Infrastructure\Comercial;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $promocion_id
 * @property string $codigo
 * @property int|null $usos_maximos
 * @property int $usos
 * @property bool $activo
 */
final class Cupon extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'cupon';

    protected $guarded = [];

    protected $casts = ['creado_en' => 'immutable_datetime'];
}
