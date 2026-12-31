<?php

namespace Pos\Infrastructure\Cadena;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $tipo
 * @property int $origen_id
 * @property int $propio_id
 */
final class Adoptada extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'carta_adoptada';

    protected $guarded = [];
}
