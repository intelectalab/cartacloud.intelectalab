<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Pos\Infrastructure\Permisos\DeUnLocal;

/**
 * @property int $id
 * @property int $cuenta_por_pagar_id
 * @property int $monto_cent
 * @property string $forma
 * @property string|null $caja_movimiento_id
 * @property string|null $anulado_en
 */
final class PagoAProveedor extends Model implements DeUnLocal
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'pago_proveedor';

    protected $guarded = [];

    public function localId(): int
    {
        return CuentaPorPagar::query()->findOrFail($this->cuenta_por_pagar_id)->local_id;
    }
}
