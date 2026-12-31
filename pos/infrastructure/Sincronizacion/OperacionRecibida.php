<?php

namespace Pos\Infrastructure\Sincronizacion;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $resultado
 * @property string|null $motivo
 * @property string $huella
 * @property array<string, mixed> $respuesta
 */
final class OperacionRecibida extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'sincronizacion_log';

    protected $guarded = [];

    protected $casts = ['respuesta' => 'array'];
}
