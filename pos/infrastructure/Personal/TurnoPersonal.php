<?php

namespace Pos\Infrastructure\Personal;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Pos\Domain\Personal\TurnoProgramado;

/**
 * @property int $id
 * @property int $local_id
 * @property int $usuario_id
 * @property string $fecha
 * @property string $inicio
 * @property string $fin
 * @property string|null $puesto
 * @property int $costo_hora_cent
 */
final class TurnoPersonal extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'turno_personal';

    protected $guarded = [];

    public function programado(): TurnoProgramado
    {
        return new TurnoProgramado($this->usuario_id, $this->inicio, $this->fin, $this->costo_hora_cent);
    }
}
