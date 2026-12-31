<?php

namespace Pos\Infrastructure\Carta;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $producto_id
 * @property int $grupo_id
 * @property int $orden
 */
final class GrupoDeProducto extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'producto_modificador_grupo';

    protected $guarded = [];
}
