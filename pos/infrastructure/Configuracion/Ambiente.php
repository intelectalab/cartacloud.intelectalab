<?php

namespace Pos\Infrastructure\Configuracion;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $local_id
 * @property int $caja_id
 * @property bool $activo
 */
final class Ambiente extends Model implements DeConfiguracion
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'ambiente';

    protected $guarded = [];
}
