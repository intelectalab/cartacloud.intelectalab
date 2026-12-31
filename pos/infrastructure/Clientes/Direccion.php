<?php

namespace Pos\Infrastructure\Clientes;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $cliente_id
 * @property string $direccion
 * @property string|null $referencia
 * @property string|null $retirada_en
 */
final class Direccion extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'cliente_direccion';

    protected $guarded = [];
}
