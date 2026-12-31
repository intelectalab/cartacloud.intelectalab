<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Pos\Domain\Costeo\EstadoDeOrden;

/**
 * @property int $id
 * @property int $local_id
 * @property int $proveedor_id
 * @property int $numero
 * @property EstadoDeOrden $estado
 * @property int|null $creado_por
 * @property string|null $entrega_en
 * @property string|null $nota
 * @property int|null $cancelado_por
 * @property string|null $cancelado_motivo
 */
final class OrdenDeCompra extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'orden_compra';

    protected $guarded = [];

    protected $casts = ['estado' => EstadoDeOrden::class];
}
