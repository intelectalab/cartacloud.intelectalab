<?php

namespace Pos\Infrastructure\Canales;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $producto_id
 * @property string $nombre
 * @property int $cantidad_mil
 * @property int $precio_unit_cent
 * @property int $total_cent
 * @property list<array{modificador_id: int, nombre: string, precio_cent: int}> $opciones
 * @property string|null $nota
 */
final class LineaDePedido extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'pedido_en_linea_detalle';

    protected $guarded = [];

    protected $casts = ['opciones' => 'array'];
}
