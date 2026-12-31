<?php

namespace Pos\Infrastructure\Permisos;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $rol_id
 * @property string $capacidad
 */
final class CapacidadDeRol extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'rol_capacidad';

    protected $guarded = [];
}
