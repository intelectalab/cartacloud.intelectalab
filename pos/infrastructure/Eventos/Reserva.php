<?php

namespace Pos\Infrastructure\Eventos;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $ambiente_id
 * @property string $estado
 */
final class Reserva extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'reserva';

    protected $guarded = [];
}
