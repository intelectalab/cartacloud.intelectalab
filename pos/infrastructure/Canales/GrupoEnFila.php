<?php

namespace Pos\Infrastructure\Canales;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int $local_id
 * @property string $nombre
 * @property string|null $telefono
 * @property int $personas
 * @property int|null $estimado_min
 * @property string|null $seguimiento
 * @property CarbonImmutable $registrado_en
 * @property CarbonImmutable|null $avisado_en
 * @property CarbonImmutable|null $resuelto_en
 * @property string|null $resultado
 */
final class GrupoEnFila extends Model
{
    use HasUuids;
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'fila_virtual';

    protected $guarded = [];

    protected $casts = ['registrado_en' => 'immutable_datetime', 'avisado_en' => 'immutable_datetime', 'resuelto_en' => 'immutable_datetime'];
}
