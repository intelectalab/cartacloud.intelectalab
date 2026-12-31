<?php

namespace Pos\Infrastructure\Eventos;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $cotizacion_id
 * @property int|null $producto_id
 * @property string $descripcion
 * @property int $cantidad_mil
 * @property int $precio_unit_cent
 * @property int $costo_unit_mc
 * @property string $afectacion_igv
 * @property bool $sin_costo
 */
final class LineaDeCotizacion extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'cotizacion_linea';

    protected $guarded = [];
}
