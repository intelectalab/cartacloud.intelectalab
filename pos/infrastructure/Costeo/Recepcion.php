<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Pos\Infrastructure\Permisos\DeUnLocal;

/**
 * @property int $id
 * @property int $almacen_id
 * @property int $proveedor_id
 * @property string $tipo_comprobante
 * @property string|null $doc_proveedor
 * @property int|null $recibido_por
 * @property string $recibido_en
 * @property int $total_cent
 * @property int|null $orden_compra_id
 */
final class Recepcion extends Model implements DeUnLocal
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'recepcion';

    protected $guarded = [];

    public function localId(): int
    {
        return Almacen::query()->findOrFail($this->almacen_id)->local_id;
    }
}
