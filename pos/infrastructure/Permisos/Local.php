<?php

namespace Pos\Infrastructure\Permisos;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Pos\Infrastructure\Configuracion\DeConfiguracion;

/**
 * @property int $id
 * @property string $nombre
 * @property bool $activo
 * @property string $hora_corte
 * @property int $recargo_consumo_bp
 * @property string|null $recargo_texto
 */
final class Local extends Model implements DeConfiguracion
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'local';

    protected $guarded = [];
}
