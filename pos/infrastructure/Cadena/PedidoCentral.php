<?php

namespace Pos\Infrastructure\Cadena;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Pos\Domain\Cadena\EstadoDePedido;
use Pos\Infrastructure\Permisos\DeUnLocal;

/**
 * @property int $id
 * @property int $local_origen_id
 * @property int $central_id
 * @property EstadoDePedido $estado
 * @property string $pedido_en
 * @property string|null $despachado_en
 * @property string|null $recibido_en
 * @property string|null $nota
 * @property string|null $diferencia_nota
 * @property string|null $anulado_en
 * @property string|null $anulado_motivo
 */
final class PedidoCentral extends Model implements DeUnLocal
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'pedido_central';

    protected $guarded = [];

    protected $casts = ['estado' => EstadoDePedido::class];

    public function localId(): int
    {
        return $this->local_origen_id;
    }
}
