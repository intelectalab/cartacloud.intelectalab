<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $receta_version_id
 * @property int $insumo_id
 * @property int $cantidad_neta_mil
 * @property int $rendimiento_bp
 */
final class LineaDeVersion extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'receta_linea';

    protected $guarded = [];
}
