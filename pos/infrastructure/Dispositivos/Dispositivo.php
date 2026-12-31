<?php

namespace Pos\Infrastructure\Dispositivos;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int $local_id
 * @property int|null $caja_id
 * @property string $modo
 * @property string $nombre
 * @property string $token_hash
 * @property CarbonImmutable $registrado_en
 * @property CarbonImmutable|null $ultimo_contacto
 * @property int|null $desfase_ms
 * @property string|null $version_app
 * @property CarbonImmutable|null $revocado_en
 * @property string|null $revocado_motivo
 */
final class Dispositivo extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'dispositivo';

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['token_hash'];

    protected $casts = ['registrado_en' => 'immutable_datetime', 'ultimo_contacto' => 'immutable_datetime', 'revocado_en' => 'immutable_datetime'];
}
