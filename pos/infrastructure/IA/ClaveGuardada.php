<?php

namespace Pos\Infrastructure\IA;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $proveedor
 * @property string|null $clave
 * @property string|null $retirada_en
 */
final class ClaveGuardada extends Model
{
    public $timestamps = false;

    protected $table = 'nucleo.ia_clave';

    protected $guarded = [];

    protected $hidden = ['clave'];

    protected $casts = ['clave' => 'encrypted'];

    public static function vigente(string $proveedor): ?Clave
    {
        try {
            $clave = self::query()->where('proveedor', $proveedor)->whereNull('retirada_en')->first()?->clave;

            return $clave === null ? null : new Clave($clave);
        } catch (DecryptException|ClaveMalEscrita $falla) {
            report($falla);

            return null;
        }
    }

    public static function guardadaEn(string $proveedor): ?string
    {
        $fecha = self::query()->where('proveedor', $proveedor)->whereNull('retirada_en')->value('creado_en');

        return is_string($fecha) ? Carbon::parse($fecha)->toIso8601ZuluString() : null;
    }

    public static function reemplazar(string $proveedor, Clave $clave): void
    {
        DB::transaction(function () use ($proveedor, $clave): void {
            self::query()->where('proveedor', $proveedor)->whereNull('retirada_en')
                ->update(['clave' => null, 'retirada_en' => DB::raw('now()')]);
            self::query()->create(['proveedor' => $proveedor, 'clave' => $clave->revelar()]);
        });
    }
}
