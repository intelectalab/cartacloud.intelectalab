<?php

namespace Pos\Infrastructure\Canales;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $local_id
 * @property int|null $mesa_id
 * @property string $tipo
 * @property string $codigo
 * @property string|null $retirado_en
 */
final class EnlacePublico extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'enlace_publico';

    protected $guarded = [];
}
