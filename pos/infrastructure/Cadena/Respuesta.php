<?php

namespace Pos\Infrastructure\Cadena;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $ejecucion_id
 * @property int $item_id
 * @property bool $cumple
 * @property string|null $foto_url
 * @property string|null $comentario
 */
final class Respuesta extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'checklist_respuesta';

    protected $guarded = [];
}
