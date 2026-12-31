<?php

namespace Pos\Infrastructure\Cadena;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $pedido_id
 * @property int $insumo_id
 * @property int $pedido_mil
 * @property int|null $despachado_mil
 * @property int|null $recibido_mil
 * @property int|null $lote_id
 * @property int|null $costo_unit_mc
 */
final class LineaDePedido extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'pedido_central_linea';

    protected $guarded = [];
}
