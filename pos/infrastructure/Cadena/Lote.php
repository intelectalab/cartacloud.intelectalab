<?php

namespace Pos\Infrastructure\Cadena;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $local_id
 * @property int $insumo_id
 * @property int $receta_version_id
 * @property int $teorico_mil
 * @property int $producido_mil
 * @property int $costo_total_cent
 * @property int $costo_unit_mc
 * @property string $producido_en
 * @property string $codigo_lote
 */
final class Lote extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'lote_produccion';

    protected $guarded = [];
}
