<?php

namespace Pos\Infrastructure\Personal;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $usuario_id
 * @property string $nombre
 * @property string|null $puesto
 * @property int $horas_mil
 * @property int $factor_bp
 * @property int $monto_cent
 */
final class LineaDeLiquidacion extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'liquidacion_linea';

    protected $primaryKey = 'liquidacion_id';

    protected $guarded = [];
}
