<?php

namespace Pos\Infrastructure\Clientes;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $tipo_doc
 * @property string|null $num_doc
 * @property string|null $nombre
 * @property string|null $telefono
 * @property string|null $correo
 * @property CarbonImmutable $creado_en
 * @property CarbonImmutable|null $anonimizado_en
 */
final class Cliente extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'cliente';

    protected $guarded = [];

    protected $casts = ['creado_en' => 'immutable_datetime', 'anonimizado_en' => 'immutable_datetime'];
}
