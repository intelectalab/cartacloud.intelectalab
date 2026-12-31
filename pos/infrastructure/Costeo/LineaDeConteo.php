<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $inventario_id
 * @property int $insumo_id
 * @property int $contado_mil
 * @property int|null $teorico_mil
 * @property string|null $causa_diferencia
 */
final class LineaDeConteo extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'inventario_fisico_linea';

    protected $guarded = [];
}
