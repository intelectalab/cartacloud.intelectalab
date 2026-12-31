<?php

namespace Pos\Infrastructure\Caja;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Pos\Domain\Caja\EstadoDelTurno;

/**
 * @property string $id
 * @property int $local_id
 * @property int $caja_id
 * @property int $fondo_cent
 * @property EstadoDelTurno $estado
 */
final class TurnoDeCaja extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'turno_caja';

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['estado' => EstadoDelTurno::class];
}
