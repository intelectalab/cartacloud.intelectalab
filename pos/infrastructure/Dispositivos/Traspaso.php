<?php

namespace Pos\Infrastructure\Dispositivos;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 */
final class Traspaso extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'traspaso_caja';

    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';
}
