<?php

namespace Pos\Infrastructure\Sincronizacion;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int $local_id
 * @property int|null $caja_id
 * @property string|null $turno_id
 * @property string $dia_operativo
 * @property string|null $cobrada_en
 * @property int $total_cent
 * @property string $estado
 */
final class VentaRecibida extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'venta';

    protected $keyType = 'string';

    protected $guarded = [];
}
