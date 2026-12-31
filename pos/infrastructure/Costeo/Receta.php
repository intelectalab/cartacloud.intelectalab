<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $producto_id
 * @property int|null $insumo_id
 */
final class Receta extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'receta';

    protected $guarded = [];
}
