<?php

namespace Pos\Infrastructure\Sitio;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $tipo
 * @property string $ruta
 * @property string $titulo
 * @property array<string, mixed> $borrador
 * @property array<string, mixed>|null $publicado
 * @property string|null $publicado_en
 * @property string|null $archivado_en
 * @property string $cambiado_en
 */
final class Documento extends Model
{
    public $timestamps = false;

    protected $table = 'sitio_documento';

    protected $guarded = [];

    protected $casts = ['borrador' => 'array', 'publicado' => 'array'];
}
