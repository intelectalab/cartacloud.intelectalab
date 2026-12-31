<?php

namespace Pos\Infrastructure\Carta;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $categoria_id
 * @property int|null $variante_de_id
 * @property string $nombre
 * @property bool $activo
 */
final class Producto extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'producto';

    protected $guarded = [];
}
