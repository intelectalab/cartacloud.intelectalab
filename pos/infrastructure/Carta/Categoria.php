<?php

namespace Pos\Infrastructure\Carta;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nombre
 * @property int $orden
 * @property bool $activa
 */
final class Categoria extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'categoria';

    protected $guarded = [];
}
