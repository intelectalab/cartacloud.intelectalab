<?php

namespace Pos\Infrastructure\Personal;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Pos\Domain\Personal\TipoDeMarcacion;

/**
 * @property string $id
 * @property int $local_id
 * @property int $usuario_id
 * @property TipoDeMarcacion $tipo
 * @property CarbonImmutable $ocurrido_en
 * @property int|null $registrada_por
 * @property string|null $motivo
 */
final class MarcacionGuardada extends Model
{
    use HasUuids, PerteneceATenant;

    public $timestamps = false;

    protected $table = 'marcacion';

    protected $guarded = [];

    protected $casts = ['tipo' => TipoDeMarcacion::class, 'ocurrido_en' => 'immutable_datetime'];
}
