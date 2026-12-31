<?php

namespace Core\Auth\Interno;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $cuenta_id
 * @property string $nombre
 * @property string|null $suspendido_en
 * @property string|null $suspendido_motivo
 * @property string $creado_en
 */
final class Operador extends Model
{
    public $timestamps = false;

    protected $table = 'nucleo.operador';

    protected $guarded = [];
}
