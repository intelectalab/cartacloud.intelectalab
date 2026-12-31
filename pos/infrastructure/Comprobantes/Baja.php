<?php

namespace Pos\Infrastructure\Comprobantes;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $comprobante_id
 * @property string $motivo
 * @property int $solicitado_por
 * @property string|null $ticket_sunat
 * @property string $estado
 * @property string $creado_en
 * @property string|null $generada_el
 * @property int|null $correlativo
 * @property int|null $resumen_id
 * @property int $intentos
 * @property string|null $proximo_envio_en
 * @property string|null $envio_detenido
 * @property string|null $codigo_sunat
 * @property string|null $mensaje
 */
final class Baja extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'comunicacion_baja';

    protected $guarded = [];

    public static function vigenteDe(string $comprobanteId): ?self
    {
        return self::query()->where('comprobante_id', $comprobanteId)->where('estado', '<>', 'rechazada')->first();
    }

    public static function ultimaDe(string $comprobanteId): ?self
    {
        return self::query()->where('comprobante_id', $comprobanteId)->orderByDesc('id')->first();
    }

    public function numero(): ?string
    {
        return $this->generada_el === null ? null : 'RA-'.str_replace('-', '', $this->generada_el)."-$this->correlativo";
    }
}
