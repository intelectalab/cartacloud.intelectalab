<?php

namespace Pos\Infrastructure\Pronostico;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $local_id
 * @property string $tipo
 * @property array{valor: int, habitual: int} $detalle
 * @property string $severidad
 * @property string $dia_operativo
 * @property string|null $vista_en
 * @property string|null $descartada_en
 */
final class AnomaliaGuardada extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'anomalia';

    protected $guarded = [];

    protected $casts = ['detalle' => 'array'];
}
