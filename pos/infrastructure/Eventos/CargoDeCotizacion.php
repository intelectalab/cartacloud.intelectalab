<?php

namespace Pos\Infrastructure\Eventos;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $cotizacion_id
 * @property string $concepto
 * @property string|null $descripcion
 * @property int $monto_cent
 * @property int $costo_cent
 */
final class CargoDeCotizacion extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'cotizacion_cargo';

    protected $guarded = [];
}
