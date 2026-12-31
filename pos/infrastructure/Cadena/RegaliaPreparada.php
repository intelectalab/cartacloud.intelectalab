<?php

namespace Pos\Infrastructure\Cadena;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $red_id
 * @property string $desde
 * @property string $hasta
 * @property int $venta_neta_cent
 * @property int $regalia_bp
 * @property int $marketing_bp
 * @property int $regalia_cent
 * @property int $marketing_cent
 * @property string $ruc
 * @property string $razon_social
 * @property string $preparada_en
 * @property string|null $comprobante_id
 * @property string|null $anulada_en
 * @property string|null $anulada_motivo
 */
final class RegaliaPreparada extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'regalia';

    protected $guarded = [];
}
