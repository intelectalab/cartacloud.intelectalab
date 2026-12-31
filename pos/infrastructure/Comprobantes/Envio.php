<?php

namespace Pos\Infrastructure\Comprobantes;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Pos\Infrastructure\Reloj;

/**
 * @property int $id
 * @property string $comprobante_id
 * @property int $intento
 * @property string $enviado_en
 * @property string $resultado
 * @property string|null $codigo_sunat
 * @property string|null $mensaje
 */
final class Envio extends Model
{
    use PerteneceATenant;

    public const string ERROR_DE_RED = 'error_red';

    public const string ERROR_DE_SUNAT = 'error_sunat';

    public const string RECHAZADO = 'rechazado';

    private const int LARGO_DEL_MENSAJE = 1000;

    public $timestamps = false;

    protected $table = 'comprobante_envio';

    protected $guarded = [];

    public static function anotar(string $comprobanteId, string $resultado, ?string $codigo, ?string $mensaje): int
    {
        $intento = 1 + (int) self::query()->where('comprobante_id', $comprobanteId)->max('intento');
        self::query()->create([
            'comprobante_id' => $comprobanteId, 'intento' => $intento, 'enviado_en' => Reloj::ahora(), 'resultado' => $resultado,
            'codigo_sunat' => $codigo, 'mensaje' => $mensaje === null ? null : mb_substr($mensaje, 0, self::LARGO_DEL_MENSAJE),
        ]);

        return $intento;
    }
}
