<?php

namespace Pos\Infrastructure\Cadena;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $franquiciado_empresa_id
 * @property string $nombre
 * @property string $ruc
 * @property string $razon_social
 * @property int $regalia_bp
 * @property int $marketing_bp
 * @property bool $comparte_reportes
 * @property string $desde
 * @property string|null $terminada_en
 */
final class Red extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'red_franquicia';

    protected $guarded = [];
}
