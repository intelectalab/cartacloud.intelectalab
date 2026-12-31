<?php

namespace Pos\Infrastructure\Dispositivos;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Pos\Infrastructure\Permisos\Local;

/**
 * @property int $id
 * @property int $local_id
 * @property string $nombre
 * @property bool $activa
 * @property-read Local $local
 * @property-read Dispositivo|null $equipo
 * @property-read Collection<int, Dispositivo> $anteriores
 * @property-read Collection<int, Serie> $series
 * @property-read CodigoDeEnlace|null $codigo
 */
final class CajaConEquipo extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'caja';

    protected $guarded = [];

    /** @return Builder<self> */
    public static function consulta(): Builder
    {
        return self::query()->with(['local', 'equipo', 'codigo', 'series']);
    }

    /** @return BelongsTo<Local, $this> */
    public function local(): BelongsTo
    {
        return $this->belongsTo(Local::class);
    }

    /** @return HasOne<Dispositivo, $this> */
    public function equipo(): HasOne
    {
        return $this->hasOne(Dispositivo::class, 'caja_id')->whereNull('revocado_en');
    }

    /** @return HasMany<Dispositivo, $this> */
    public function anteriores(): HasMany
    {
        return $this->hasMany(Dispositivo::class, 'caja_id')->whereNotNull('revocado_en')->orderByDesc('revocado_en');
    }

    /** @return HasMany<Serie, $this> */
    public function series(): HasMany
    {
        return $this->hasMany(Serie::class, 'caja_id')->orderBy('serie');
    }

    /** @return HasOne<CodigoDeEnlace, $this> */
    public function codigo(): HasOne
    {
        return $this->hasOne(CodigoDeEnlace::class, 'caja_id')->whereNull('usado_en')->whereNull('anulado_en')->whereRaw('vence_en > now()');
    }
}
