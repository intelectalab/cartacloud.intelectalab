<?php

namespace Pos\Infrastructure\Comercial;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $componente_id
 * @property int $producto_id
 * @property int $recargo_cent
 */
final class SustitutoDeCombo extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'combo_sustituto';

    protected $guarded = [];

    protected $casts = ['retirado_en' => 'immutable_datetime'];
}
