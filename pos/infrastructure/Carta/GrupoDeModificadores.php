<?php

namespace Pos\Infrastructure\Carta;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $nombre
 * @property int $minimo
 * @property int $maximo
 * @property bool $activo
 * @property-read Collection<int, Modificador> $modificadores
 */
final class GrupoDeModificadores extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'modificador_grupo';

    protected $guarded = [];

    /** @return HasMany<Modificador, $this> */
    public function modificadores(): HasMany
    {
        return $this->hasMany(Modificador::class, 'grupo_id')->orderBy('id');
    }
}
