<?php

namespace Pos\Infrastructure\Permisos;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Pos\Domain\Permisos\AjustesDeSeguridad;
use Pos\Domain\Permisos\Topes;

/**
 * @property int $id
 * @property string $nombre
 * @property bool $de_fabrica
 * @property int $tope_descuento_bp
 * @property int $tope_cortesia_cent
 * @property int $tope_faltante_cent
 * @property bool $pide_pin
 * @property bool $autoriza_lo_propio
 * @property string|null $archivado_en
 * @property-read Collection<int, CapacidadDeRol> $permisosVigentes
 */
final class Rol extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'rol';

    protected $guarded = [];

    /** @return array<string, int> */
    public static function columnasDeTopes(Topes $topes): array
    {
        return [
            'tope_descuento_bp' => $topes->descuentoBp,
            'tope_cortesia_cent' => $topes->cortesiaCent,
            'tope_faltante_cent' => $topes->faltanteCent,
        ];
    }

    /** @return HasMany<CapacidadDeRol, $this> */
    public function permisosVigentes(): HasMany
    {
        return $this->hasMany(CapacidadDeRol::class, 'rol_id')->whereNull('retirada_en');
    }

    public function ajustes(): AjustesDeSeguridad
    {
        return new AjustesDeSeguridad($this->pide_pin, $this->autoriza_lo_propio);
    }

    public function topes(): Topes
    {
        return new Topes($this->tope_descuento_bp, $this->tope_cortesia_cent, $this->tope_faltante_cent);
    }
}
