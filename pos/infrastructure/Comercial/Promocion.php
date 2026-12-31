<?php

namespace Pos\Infrastructure\Comercial;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nombre
 * @property string $tipo
 * @property array<string, mixed> $regla
 * @property CarbonImmutable $desde
 * @property CarbonImmutable|null $hasta
 * @property bool $requiere_cupon
 * @property int|null $usos_maximos
 * @property int|null $usos_por_cliente
 * @property bool $activa
 * @property CarbonImmutable|null $archivada_en
 */
final class Promocion extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'promocion';

    protected $guarded = [];

    protected $casts = ['regla' => 'array', 'desde' => 'immutable_datetime', 'hasta' => 'immutable_datetime', 'archivada_en' => 'immutable_datetime'];
}
