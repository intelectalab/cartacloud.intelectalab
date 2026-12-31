<?php

namespace Pos\Infrastructure\Carta;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $local_id
 * @property string $nombre
 * @property int $umbral_alerta_seg
 * @property int $umbral_critico_seg
 * @property bool $activa
 */
final class Area extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'area_preparacion';

    protected $guarded = [];
}
