<?php

namespace Core\Auth\Acceso;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $cuenta_id
 * @property int $usuario_id
 * @property string|null $suspendida_en
 */
final class Membresia extends Model
{
    public $timestamps = false;

    protected $table = 'nucleo.membresia';

    protected $guarded = [];
}
