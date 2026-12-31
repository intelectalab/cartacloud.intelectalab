<?php

namespace Pos\Infrastructure\Clientes;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Pos\Infrastructure\Costeo\Calendario;

/**
 * @property int $id
 * @property string $codigo
 * @property int $saldo_cent
 * @property string|null $vence_en
 * @property int|null $cliente_id
 * @property CarbonImmutable $creada_en
 * @property string|null $anulada_en
 */
final class TarjetaDeRegalo extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'tarjeta_regalo';

    protected $guarded = [];

    protected $casts = ['creada_en' => 'immutable_datetime'];

    public function estado(): string
    {
        return match (true) {
            $this->anulada_en !== null => 'anulada',
            $this->vence_en !== null && $this->vence_en < now(Calendario::ZONA)->toDateString() => 'vencida',
            $this->saldo_cent === 0 => 'consumida',
            default => 'vigente',
        };
    }
}
