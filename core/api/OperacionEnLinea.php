<?php

namespace Core\Api;

use Core\Auth\Tenancy\PerteneceATenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * @property string $huella
 * @property int $estado_http
 * @property string|null $respuesta
 * @property string|null $respuesta_borrada_en
 */
final class OperacionEnLinea extends Model
{
    use PerteneceATenant;

    public $timestamps = false;

    protected $table = 'operacion_en_linea';

    protected $guarded = [];

    /** @param  array<string, mixed>  $variables */
    public static function vaciarLasQueCumplen(string $rutaJson, array $variables): void
    {
        self::query()->whereNotNull('respuesta')
            ->whereRaw('jsonb_path_exists(respuesta::jsonb, ?::jsonpath, ?::jsonb)', [$rutaJson, json_encode($variables, JSON_THROW_ON_ERROR)])
            ->update(['respuesta' => null, 'respuesta_borrada_en' => DB::raw('now()')]);
    }
}
