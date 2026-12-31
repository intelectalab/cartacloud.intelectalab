<?php

namespace Core\Auth\Acceso;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $membresia_id
 */
final class Enlace extends Model
{
    public $timestamps = false;

    protected $table = 'nucleo.enlace_de_acceso';

    protected $guarded = [];
}
