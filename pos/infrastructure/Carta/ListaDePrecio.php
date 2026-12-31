<?php

namespace Pos\Infrastructure\Carta;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nombre
 * @property int|null $local_id
 * @property string|null $canal
 */
final class ListaDePrecio extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'lista_precio';

    protected $guarded = [];
}
