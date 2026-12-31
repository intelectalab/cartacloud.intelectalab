<?php

namespace Pos\Infrastructure\Comprobantes;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $resumen_id
 * @property string $comprobante_id
 * @property string $condicion
 */
final class ItemDeResumen extends Model
{
    use PerteneceATenant;

    public const string ADICIONAR = 'adicionar';

    public const string ANULAR = 'anular';

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'resumen_diario_item';

    protected $primaryKey = 'comprobante_id';

    protected $keyType = 'string';

    protected $guarded = [];
}
