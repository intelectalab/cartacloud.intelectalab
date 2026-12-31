<?php

namespace Pos\Infrastructure\Cadena;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $plantilla_id
 * @property string $texto
 * @property bool $obligatorio
 * @property bool $exige_foto
 * @property int $peso
 * @property int $orden
 */
final class ItemDePlantilla extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'checklist_item';

    protected $guarded = [];
}
