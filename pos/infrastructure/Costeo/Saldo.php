<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $almacen_id
 * @property int $insumo_id
 * @property int $cantidad_mil
 * @property int $costo_promedio_mc
 */
final class Saldo extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'insumo_stock';

    protected $guarded = [];
}
