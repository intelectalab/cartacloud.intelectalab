<?php

namespace Pos\Infrastructure\Comprobantes;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $comprobante_id
 * @property int $orden
 * @property string $descripcion
 * @property int $cantidad_mil
 * @property string $unidad
 * @property int $precio_unit_cent
 * @property int $valor_venta_cent
 * @property int $igv_cent
 * @property int $tasa_bp
 * @property string $afectacion_igv
 * @property bool $es_recargo_consumo
 * @property int|null $icbper_bolsas
 * @property int|null $origen_orden
 */
final class Detalle extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'comprobante_detalle';

    protected $guarded = [];
}
