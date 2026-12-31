<?php

namespace Pos\Infrastructure\Comprobantes;

use Core\Auth\Tenancy\PerteneceATenant;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Pos\Domain\Comprobantes\EstadoDelComprobante;
use Pos\Infrastructure\Costeo\Calendario;

/**
 * @property string $id
 * @property int $local_id
 * @property string|null $venta_id
 * @property string|null $dia_operativo
 * @property int $serie_id
 * @property string $tipo
 * @property string $serie
 * @property int $correlativo
 * @property string $emitido_en
 * @property string|null $cliente_tipo_doc
 * @property string|null $cliente_num_doc
 * @property string|null $cliente_nombre
 * @property string|null $cliente_direccion
 * @property int $total_gravado_cent
 * @property int $total_exonerado_cent
 * @property int $total_inafecto_cent
 * @property int $total_igv_cent
 * @property int $total_icbper_cent
 * @property int $total_recargo_cent
 * @property int $importe_total_cent
 * @property string $regimen_igv
 * @property string|null $modifica_id
 * @property string|null $motivo_codigo
 * @property string|null $motivo_nota
 * @property string|null $reemplaza_a
 * @property EstadoDelComprobante $estado
 * @property string|null $hash
 * @property string|null $proximo_envio_en
 * @property string|null $envio_detenido
 */
final class Comprobante extends Model
{
    use PerteneceATenant;

    public const string FACTURA = '01';

    public const string BOLETA = '03';

    public const string NOTA_DE_CREDITO = '07';

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'comprobante';

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['estado' => EstadoDelComprobante::class];

    public function numero(): string
    {
        return "$this->serie-$this->correlativo";
    }

    public function enLima(): DateTimeImmutable
    {
        return new DateTimeImmutable($this->emitido_en)->setTimezone(new DateTimeZone(Calendario::ZONA));
    }

    public function fecha(): string
    {
        return $this->enLima()->format('Y-m-d');
    }

    public function esNota(): bool
    {
        return $this->tipo === self::NOTA_DE_CREDITO;
    }

    public function original(): ?self
    {
        return $this->modifica_id === null ? null : self::query()->findOrFail($this->modifica_id);
    }

    public function vaEnResumen(): bool
    {
        return ($this->original()->tipo ?? $this->tipo) === self::BOLETA;
    }

    /** @return Collection<int, Detalle> */
    public function lineas(): Collection
    {
        return Detalle::query()->where('comprobante_id', $this->id)->orderBy('orden')->get();
    }

    /** @return Builder<self> */
    public static function emitidosEntre(string $desde, string $hasta): Builder
    {
        return self::query()
            ->when($desde !== '', fn (Builder $filas) => $filas->whereRaw("emitido_en >= (?::date at time zone 'America/Lima')", [$desde]))
            ->when($hasta !== '', fn (Builder $filas) => $filas->whereRaw("emitido_en < ((?::date + 1) at time zone 'America/Lima')", [$hasta]));
    }

    /** @return Builder<self> */
    public function notas(): Builder
    {
        return self::query()->where('modifica_id', $this->id)->where('tipo', self::NOTA_DE_CREDITO)->whereIn('estado', EstadoDelComprobante::vigentes());
    }
}
