<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $local_id
 * @property int $proveedor_id
 * @property int|null $recepcion_id
 * @property int $monto_cent
 * @property int $saldo_cent
 * @property string|null $vence_en
 */
final class CuentaPorPagar extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'cuenta_por_pagar';

    protected $guarded = [];
}
