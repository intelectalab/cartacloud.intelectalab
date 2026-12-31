<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int $insumo_id
 * @property string $tipo
 * @property int $cantidad_mil
 * @property int $costo_unit_mc
 * @property string $creado_en
 */
final class Movimiento extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'movimiento_inventario';

    protected $guarded = [];
}
