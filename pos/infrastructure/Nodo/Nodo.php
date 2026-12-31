<?php

namespace Pos\Infrastructure\Nodo;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int $local_id
 * @property string $token_hash
 * @property string|null $version
 * @property string|null $ip_local
 * @property CarbonImmutable $registrado_en
 * @property CarbonImmutable|null $ultimo_contacto
 * @property CarbonImmutable|null $revocado_en
 * @property list<array{id: int, estado: string}> $impresoras
 * @property list<string> $impresoras_del_sistema
 */
final class Nodo extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'nodo_local';

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'registrado_en' => 'immutable_datetime', 'ultimo_contacto' => 'immutable_datetime', 'revocado_en' => 'immutable_datetime',
        'impresoras' => 'array', 'impresoras_del_sistema' => 'array',
    ];

    public function encendido(): bool
    {
        return $this->ultimo_contacto?->isAfter(now()->subSeconds(config()->integer('nodo.segundos_encendido'))) ?? false;
    }
}
