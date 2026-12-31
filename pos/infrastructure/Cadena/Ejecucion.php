<?php

namespace Pos\Infrastructure\Cadena;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int $local_id
 * @property int $plantilla_id
 * @property int $usuario_id
 * @property list<int> $items
 * @property string $iniciado_en
 * @property string|null $firmado_en
 * @property string|null $anulada_en
 * @property int|null $puntaje_bp
 */
final class Ejecucion extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'checklist_ejecucion';

    protected $guarded = [];

    protected $casts = ['items' => 'array'];
}
