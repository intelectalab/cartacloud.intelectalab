<?php

namespace Pos\Infrastructure\Cadena;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $local_id
 * @property string|null $ejecucion_id
 * @property int|null $item_id
 * @property string $descripcion
 * @property string $estado
 * @property string $creado_en
 * @property string|null $resuelta_en
 * @property string|null $solucion
 */
final class Incidencia extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'incidencia';

    protected $guarded = [];
}
