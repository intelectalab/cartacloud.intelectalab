<?php

namespace Pos\Infrastructure\Caja;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/** @property string $id */
final class MovimientoGuardado extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'caja_movimiento';

    protected $keyType = 'string';

    protected $guarded = [];
}
