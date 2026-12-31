<?php

namespace Pos\Infrastructure\Configuracion;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $local_id
 * @property int|null $area_preparacion_id
 * @property bool $activa
 */
final class Impresora extends Model implements DeConfiguracion
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'impresora';

    protected $guarded = [];
}
