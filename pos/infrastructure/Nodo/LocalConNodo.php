<?php

namespace Pos\Infrastructure\Nodo;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Pos\Infrastructure\Configuracion\Impresora;

/**
 * @property int $id
 * @property string $nombre
 * @property-read Nodo|null $nodo
 * @property-read CodigoDeNodo|null $codigo
 * @property-read Collection<int, Impresora> $impresoras
 */
final class LocalConNodo extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'local';

    protected $guarded = [];

    /** @return HasOne<Nodo, $this> */
    public function nodo(): HasOne
    {
        return $this->hasOne(Nodo::class, 'local_id')->whereNull('revocado_en');
    }

    /** @return HasOne<CodigoDeNodo, $this> */
    public function codigo(): HasOne
    {
        return $this->hasOne(CodigoDeNodo::class, 'local_id')->whereNull('usado_en')->whereNull('anulado_en')->whereRaw('vence_en > now()');
    }

    /** @return HasMany<Impresora, $this> */
    public function impresoras(): HasMany
    {
        return $this->hasMany(Impresora::class, 'local_id')->where('activa', true)->orderBy('nombre');
    }
}
