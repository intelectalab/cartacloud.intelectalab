<?php

namespace Pos\Infrastructure\Sincronizacion;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int|null $producto_id
 * @property int $cantidad_mil
 */
final class LineaRecibida extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'venta_detalle';

    protected $keyType = 'string';

    protected $guarded = [];
}
