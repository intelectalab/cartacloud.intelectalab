<?php

namespace Core\Audit;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $accion
 * @property array<string, mixed>|null $detalle
 */
final class RegistroDeBitacora extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'auditoria';

    protected $guarded = [];

    protected $casts = ['detalle' => 'array'];
}
