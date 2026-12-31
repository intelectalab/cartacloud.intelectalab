<?php

namespace Pos\Infrastructure\Dispositivos;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $caja_id
 * @property int $creado_por
 * @property string $vence_en
 */
final class CodigoDeEnlace extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'codigo_enlace';

    protected $guarded = [];
}
