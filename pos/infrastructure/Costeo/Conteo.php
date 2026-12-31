<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Pos\Infrastructure\Permisos\DeUnLocal;

/**
 * @property int $id
 * @property int $almacen_id
 * @property int $iniciado_por
 * @property string $iniciado_en
 * @property string|null $cerrado_en
 * @property string $estado
 * @property string|null $declarado_en
 */
final class Conteo extends Model implements DeUnLocal
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'inventario_fisico';

    protected $guarded = [];

    public function localId(): int
    {
        return Almacen::query()->findOrFail($this->almacen_id)->local_id;
    }
}
