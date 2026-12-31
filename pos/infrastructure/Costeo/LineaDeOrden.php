<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $orden_compra_id
 * @property int $insumo_id
 * @property int $cantidad_compra_mil
 * @property int $precio_unit_cent
 */
final class LineaDeOrden extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'orden_compra_linea';

    protected $guarded = [];
}
