<?php

namespace Pos\Infrastructure\Comprobantes;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $local_id
 * @property string $fecha_emision
 * @property string $generado_el
 * @property int $correlativo
 * @property string|null $ticket_sunat
 * @property string $estado
 * @property int $intentos
 * @property string|null $proximo_envio_en
 * @property string|null $envio_detenido
 * @property string|null $codigo_sunat
 * @property string|null $mensaje
 */
final class Resumen extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'resumen_diario';

    protected $guarded = [];

    public function numero(): string
    {
        return 'RC-'.str_replace('-', '', $this->generado_el)."-$this->correlativo";
    }
}
