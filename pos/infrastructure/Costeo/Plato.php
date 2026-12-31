<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $categoria_id
 * @property string $nombre
 * @property string $afectacion_igv
 * @property bool $activo
 */
final class Plato extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'producto';

    protected $guarded = [];
}
