<?php

namespace Pos\Infrastructure\Costeo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int|null $insumo_id
 * @property int|null $producto_id
 * @property int $cantidad_mil
 * @property int $costo_cent
 * @property string $clase
 * @property string $causa
 * @property string|null $causa_texto
 * @property int|null $registrado_por
 * @property string $ocurrido_en
 */
final class MermaRegistrada extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'merma';

    protected $guarded = [];
}
