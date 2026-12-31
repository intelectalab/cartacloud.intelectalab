<?php

namespace Pos\Infrastructure\Personal;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Pos\Domain\Personal\ReglaDeReparto;

/**
 * @property int $id
 * @property int $local_id
 * @property TipoDeLiquidacion $tipo
 * @property string $desde
 * @property string $hasta
 * @property int $pozo_cent
 * @property ReglaDeReparto $regla
 * @property-read Collection<int, LineaDeLiquidacion> $lineas
 */
final class Liquidacion extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'liquidacion';

    protected $guarded = [];

    protected $casts = ['tipo' => TipoDeLiquidacion::class, 'regla' => ReglaDeReparto::class, 'factores' => 'array'];

    /** @return HasMany<LineaDeLiquidacion, $this> */
    public function lineas(): HasMany
    {
        return $this->hasMany(LineaDeLiquidacion::class, 'liquidacion_id')->orderBy('nombre')->orderBy('usuario_id');
    }
}
