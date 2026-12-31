<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $receta_id
 * @property int $numero
 * @property int $rendimiento_mil
 * @property string $vigente_desde
 * @property string|null $procedimiento
 * @property int|null $creado_por
 */
final class VersionDeReceta extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'receta_version';

    protected $guarded = [];
}
