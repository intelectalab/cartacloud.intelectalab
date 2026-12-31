<?php

namespace Pos\Infrastructure\Cadena;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $red_id
 * @property int $producto_id
 * @property string $tipo
 * @property int|null $precio_cent
 * @property string $autorizada_en
 */
final class Excepcion extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'carta_maestra_excepcion';

    protected $guarded = [];
}
