<?php

namespace Pos\Infrastructure\IA;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $funcion
 * @property int $costo_mc
 * @property string $resultado
 */
final class Inferencia extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'ia_inferencia';

    protected $guarded = [];
}
