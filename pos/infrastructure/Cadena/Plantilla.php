<?php

namespace Pos\Infrastructure\Cadena;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nombre
 * @property string $momento
 * @property bool $activa
 */
final class Plantilla extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'checklist_plantilla';

    protected $guarded = [];
}
