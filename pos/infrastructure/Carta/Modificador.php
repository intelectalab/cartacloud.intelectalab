<?php

namespace Pos\Infrastructure\Carta;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $grupo_id
 * @property string $nombre
 * @property int $precio_cent
 * @property bool $activo
 */
final class Modificador extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'modificador';

    protected $guarded = [];
}
