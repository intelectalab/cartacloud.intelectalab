<?php

namespace Pos\Infrastructure\Sincronizacion;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/** @property string $id */
final class ComprobanteRecibido extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'comprobante';

    protected $keyType = 'string';

    protected $guarded = [];
}
