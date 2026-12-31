<?php

namespace Pos\Infrastructure\Cadena;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $numero
 * @property array<string, mixed> $contenido
 * @property string $publicada_en
 */
final class CartaPublicada extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'carta_maestra';

    protected $guarded = [];

    protected $casts = ['contenido' => 'array'];
}
