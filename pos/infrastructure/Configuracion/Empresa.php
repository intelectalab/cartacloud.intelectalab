<?php

namespace Pos\Infrastructure\Configuracion;

use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $ruc
 * @property string $razon_social
 * @property string|null $nombre_comercial
 * @property string $plan
 * @property string $estado_suscripcion
 * @property int $alerta_precio_bp
 * @property bool $ayuda_encendida
 */
final class Empresa extends Model implements DeConfiguracion
{
    public $timestamps = false;

    protected $table = 'empresa';

    protected $guarded = [];

    public static function actual(): self
    {
        return self::query()->findOrFail(Tenancy::actual());
    }
}
