<?php

namespace Pos\Infrastructure\Configuracion;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $local_id
 * @property bool $activa
 */
final class Caja extends Model implements DeConfiguracion
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'caja';

    protected $guarded = [];
}
