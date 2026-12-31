<?php

namespace Pos\Infrastructure\Canales;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Pos\Domain\Canales\CanalPropio;
use Pos\Domain\Canales\EstadoDePedido;
use Pos\Infrastructure\Configuracion\Mesa;
use Pos\Infrastructure\Permisos\Persona;

/**
 * @property string $id
 * @property int $local_id
 * @property string $dia_operativo
 * @property int $numero
 * @property CanalPropio $canal
 * @property int|null $mesa_id
 * @property EstadoDePedido $estado
 * @property string $seguimiento
 * @property string|null $nombre
 * @property string|null $telefono
 * @property int|null $zona_id
 * @property string|null $zona_nombre
 * @property string|null $direccion
 * @property string|null $referencia
 * @property string|null $nota
 * @property bool $para_llevar
 * @property string $forma_de_pago
 * @property int $bolsas
 * @property int $consumo_cent
 * @property int $icbper_cent
 * @property int $envio_cent
 * @property int $total_cent
 * @property int|null $repartidor_id
 * @property string|null $venta_id
 * @property string|null $motivo
 * @property CarbonImmutable $creado_en
 * @property CarbonImmutable $estado_desde
 * @property-read Mesa|null $mesa
 * @property-read Persona|null $repartidor
 * @property-read Collection<int, LineaDePedido> $lineas
 */
final class PedidoEnLinea extends Model
{
    use HasUuids;
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'pedido_en_linea';

    protected $guarded = [];

    protected $casts = [
        'canal' => CanalPropio::class,
        'estado' => EstadoDePedido::class,
        'creado_en' => 'immutable_datetime',
        'estado_desde' => 'immutable_datetime',
    ];

    public function codigo(): string
    {
        return $this->canal->letra().$this->numero;
    }

    /** @return BelongsTo<Mesa, $this> */
    public function mesa(): BelongsTo
    {
        return $this->belongsTo(Mesa::class);
    }

    /** @return BelongsTo<Persona, $this> */
    public function repartidor(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    /** @return HasMany<LineaDePedido, $this> */
    public function lineas(): HasMany
    {
        return $this->hasMany(LineaDePedido::class, 'pedido_id')->orderBy('id');
    }
}
