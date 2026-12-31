<?php

namespace Core\Auth\Acceso;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $correo
 * @property string|null $contrasena_hash
 * @property string|null $segundo_factor_secreto
 * @property string|null $segundo_factor_activo_en
 * @property int $segundo_factor_paso
 */
final class Cuenta extends Model
{
    public $timestamps = false;

    protected $table = 'nucleo.cuenta';

    protected $guarded = [];

    protected $casts = ['segundo_factor_secreto' => 'encrypted'];
}
