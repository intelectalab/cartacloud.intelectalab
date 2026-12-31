<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $razon_social
 * @property bool $activo
 */
final class Proveedor extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'proveedor';

    protected $guarded = [];
}
