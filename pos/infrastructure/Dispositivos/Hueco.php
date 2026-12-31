<?php

namespace Pos\Infrastructure\Dispositivos;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 */
final class Hueco extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'serie_hueco';

    protected $guarded = [];
}
