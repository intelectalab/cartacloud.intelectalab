<?php

namespace Pos\Infrastructure\Comercial;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $modificador_id
 * @property int $insumo_id
 * @property int $delta_mil
 */
final class EfectoDeModificador extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'modificador_insumo';

    protected $guarded = [];

    protected $casts = ['retirado_en' => 'immutable_datetime'];
}
