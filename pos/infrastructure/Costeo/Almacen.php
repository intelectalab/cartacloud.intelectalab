<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $local_id
 */
final class Almacen extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'almacen';

    protected $guarded = [];
}
