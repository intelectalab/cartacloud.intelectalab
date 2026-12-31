<?php

namespace Pos\Infrastructure\Autorizaciones;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Pos\Domain\Autorizaciones\ViaDeAutorizacion;
use Pos\Domain\Permisos\Capacidad;

/**
 * @property string $id
 * @property int $local_id
 * @property Capacidad $capacidad
 * @property int $solicitado_por
 * @property int $autorizado_por
 * @property ViaDeAutorizacion $via
 * @property string $objeto_tipo
 * @property string $objeto_id
 * @property Carbon $ocurrido_en
 */
final class Autorizacion extends Model
{
    use HasUuids, PerteneceATenant;

    public $timestamps = false;

    protected $table = 'autorizacion';

    protected $guarded = [];

    protected $casts = ['capacidad' => Capacidad::class, 'via' => ViaDeAutorizacion::class, 'ocurrido_en' => 'datetime'];
}
