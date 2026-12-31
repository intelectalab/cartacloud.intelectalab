<?php

namespace Pos\Infrastructure\Comercial;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $cent_por_punto
 * @property int $valor_punto_cent
 * @property int|null $vence_meses
 * @property bool $activo
 * @property string|null $canje
 */
final class ProgramaDePuntos extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'programa_puntos';

    protected $guarded = [];
}
