<?php

namespace Core\Api;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $huella
 * @property int $estado_http
 * @property string|null $respuesta
 * @property string|null $respuesta_borrada_en
 */
final class OperacionEnLinea extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'operacion_en_linea';

    protected $guarded = [];
}
