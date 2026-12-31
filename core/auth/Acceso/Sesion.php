<?php

namespace Core\Auth\Acceso;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $membresia_id
 */
final class Sesion extends Model
{
    public $timestamps = false;

    protected $table = 'nucleo.sesion';

    protected $guarded = [];
}
