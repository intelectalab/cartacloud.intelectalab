<?php

namespace Pos\Infrastructure\Comprobantes;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nombre
 * @property string $contenido
 */
final class Archivo extends Model
{
    use PerteneceATenant;

    public const string XML = 'xml';

    public const string CONSTANCIA = 'constancia';

    public $timestamps = false;

    protected $table = 'comprobante_archivo';

    protected $guarded = [];

    /** @param  array{comprobante_id?: string, resumen_id?: int, baja_id?: int}  $de */
    public static function guardar(array $de, string $clase, string $nombre, string $contenido): void
    {
        self::query()->create([...$de, 'clase' => $clase, 'nombre' => $nombre, 'contenido' => $contenido]);
    }

    /** @param  array{comprobante_id?: string, resumen_id?: int, baja_id?: int}  $de */
    public static function vigente(array $de, string $clase): ?self
    {
        return self::query()->where($de)->where('clase', $clase)->orderByDesc('id')->first();
    }
}
