<?php

namespace Pos\Infrastructure\Pronostico;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $dia_operativo
 * @property array<string, mixed> $cifras
 * @property string $texto
 * @property string $redactado_por
 */
final class ResumenDelDueno extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'resumen_dueno';

    protected $guarded = [];

    protected $casts = ['cifras' => 'array'];
}
