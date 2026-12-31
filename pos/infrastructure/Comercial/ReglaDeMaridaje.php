<?php

namespace Pos\Infrastructure\Comercial;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $producto_id
 * @property int $sugerir_producto_id
 * @property string|null $texto
 * @property int $prioridad
 * @property bool $activa
 */
final class ReglaDeMaridaje extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'regla_maridaje';

    protected $guarded = [];
}
