<?php

namespace Pos\Infrastructure\Permisos;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Pos\Domain\Permisos\AjustesDeSeguridad;

/**
 * @property int $id
 * @property string $nombre
 * @property string|null $puesto
 * @property string $usuario_pos
 * @property string|null $documento
 * @property string|null $telefono
 * @property bool $activo
 * @property string|null $pin_hash
 * @property string|null $pin_sal
 * @property int|null $pin_iteraciones
 * @property bool|null $pide_pin
 * @property bool|null $autoriza_lo_propio
 * @property-read Collection<int, AsignacionDeRol> $asignaciones
 */
final class Persona extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'usuario';

    protected $guarded = [];

    protected $hidden = ['pin_hash', 'pin_sal', 'pin_iteraciones'];

    public function ajustes(): AjustesDeSeguridad
    {
        return new AjustesDeSeguridad($this->pide_pin, $this->autoriza_lo_propio);
    }

    /** @return HasMany<AsignacionDeRol, $this> */
    public function asignaciones(): HasMany
    {
        return $this->hasMany(AsignacionDeRol::class, 'usuario_id')->whereNull('retirada_en')->orderBy('id');
    }
}
