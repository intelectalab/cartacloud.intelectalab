<?php

namespace Pos\Infrastructure\Dispositivos;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $caja_id
 * @property string $tipo
 * @property string $serie
 * @property int $ultimo_correlativo_recibido
 * @property string $estado
 * @property string|null $modifica_tipo
 * @property string $emisor
 * @property string|null $congelada_en
 * @property string|null $congelada_motivo
 */
final class Serie extends Model
{
    use PerteneceATenant;

    public const string DEL_EQUIPO = 'equipo';

    public const string DEL_PANEL = 'panel';

    public $timestamps = false;

    protected $table = 'serie_comprobante';

    protected $guarded = [];
}
