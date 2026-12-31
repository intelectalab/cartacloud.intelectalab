<?php

namespace Pos\Infrastructure\Permisos;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $usuario_id
 * @property int|null $local_id
 * @property int $rol_id
 * @property-read bool|null $pide_pin
 * @property-read bool|null $autoriza_lo_propio
 * @property-read Rol $rol
 * @property-read Local|null $local
 */
final class AsignacionDeRol extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'usuario_local';

    protected $guarded = [];

    /** @return BelongsTo<Rol, $this> */
    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class);
    }

    /** @return BelongsTo<Local, $this> */
    public function local(): BelongsTo
    {
        return $this->belongsTo(Local::class);
    }
}
