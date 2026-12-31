<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $recepcion_id
 * @property int $insumo_id
 * @property int $cantidad_compra_mil
 * @property int $precio_unit_compra_cent
 * @property int $igv_unit_compra_cent
 * @property bool $da_credito_fiscal
 * @property int $costo_unit_compra_cent
 * @property int|null $variacion_precio_bp
 */
final class LineaDeRecepcion extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'recepcion_linea';

    protected $guarded = [];
}
