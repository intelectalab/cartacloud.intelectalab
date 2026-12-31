<?php

namespace Pos\Infrastructure\Configuracion;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pos\Infrastructure\Permisos\DeUnLocal;

/**
 * @property int $id
 * @property int $ambiente_id
 * @property bool $activa
 * @property Ambiente $ambiente
 */
final class Mesa extends Model implements DeConfiguracion, DeUnLocal
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'mesa';

    protected $guarded = [];

    /** @return BelongsTo<Ambiente, $this> */
    public function ambiente(): BelongsTo
    {
        return $this->belongsTo(Ambiente::class);
    }

    public function localId(): int
    {
        return $this->ambiente->local_id;
    }
}
