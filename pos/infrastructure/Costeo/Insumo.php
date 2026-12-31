<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nombre
 * @property string $unidad_compra
 * @property string $unidad_consumo
 * @property int $factor_conversion
 * @property string $modo_descarga
 * @property bool $es_preparacion
 * @property int|null $stock_minimo_mil
 * @property bool $activo
 */
final class Insumo extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'insumo';

    protected $guarded = [];
}
