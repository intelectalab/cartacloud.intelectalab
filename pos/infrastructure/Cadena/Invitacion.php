<?php

namespace Pos\Infrastructure\Cadena;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nombre
 * @property string $ruc
 * @property int $regalia_bp
 * @property int $marketing_bp
 * @property string $desde
 * @property string $vence_en
 * @property string|null $anulada_en
 */
final class Invitacion extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'franquicia_invitacion';

    protected $guarded = [];
}
