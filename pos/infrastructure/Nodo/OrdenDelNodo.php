<?php

namespace Pos\Infrastructure\Nodo;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $nodo_id
 * @property int $impresora_id
 * @property string $tipo
 * @property CarbonImmutable $pedida_en
 * @property string|null $estado
 * @property string|null $detalle
 */
final class OrdenDelNodo extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'nodo_orden';

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['pedida_en' => 'immutable_datetime'];

    public function vencida(): bool
    {
        return $this->pedida_en->isBefore(now()->subSeconds(config()->integer('nodo.segundos_para_probar')));
    }
}
