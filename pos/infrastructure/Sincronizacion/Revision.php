<?php

namespace Pos\Infrastructure\Sincronizacion;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $local_id
 * @property string $tipo
 * @property string|null $referencia_tipo
 * @property string|null $referencia_id
 * @property string|null $resuelto_en
 * @property string|null $nota
 * @property array<string, mixed> $detalle
 */
final class Revision extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'bandeja_revision';

    protected $guarded = [];

    protected $casts = ['detalle' => 'array'];
}
