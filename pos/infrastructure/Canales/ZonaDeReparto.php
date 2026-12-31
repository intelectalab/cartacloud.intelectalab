<?php

namespace Pos\Infrastructure\Canales;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Pos\Infrastructure\Configuracion\DeConfiguracion;

/**
 * @property int $id
 * @property int $local_id
 * @property string $nombre
 * @property int $costo_cent
 * @property bool $activa
 */
final class ZonaDeReparto extends Model implements DeConfiguracion
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'zona_reparto';

    protected $guarded = [];
}
