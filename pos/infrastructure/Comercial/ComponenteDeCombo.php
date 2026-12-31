<?php

namespace Pos\Infrastructure\Comercial;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $combo_id
 * @property int $producto_id
 * @property int $cantidad_mil
 * @property int $orden
 */
final class ComponenteDeCombo extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'combo_componente';

    protected $guarded = [];

    protected $casts = ['retirado_en' => 'immutable_datetime'];
}
