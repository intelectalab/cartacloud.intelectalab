<?php

namespace Core\Notify;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $clave
 * @property string $tipo
 * @property string $destino
 * @property array<string, mixed>|null $contenido
 * @property string $estado
 * @property int $intentos
 * @property string|null $motivo
 * @property bool $en_duda
 * @property int|null $conexion_id
 * @property string $creado_en
 * @property string|null $terminado_en
 * @property bool $vencido
 * @property bool $muy_antiguo
 */
final class Envio extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'nucleo.correo_envio';

    protected $guarded = [];

    protected $hidden = ['contenido'];

    protected $casts = ['contenido' => 'encrypted:array', 'en_duda' => 'boolean', 'vencido' => 'boolean', 'muy_antiguo' => 'boolean'];
}
