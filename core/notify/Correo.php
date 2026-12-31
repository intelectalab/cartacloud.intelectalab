<?php

namespace Core\Notify;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

final class Correo
{
    private const int HORAS_DE_VIDA = 24;

    public static function activo(): bool
    {
        return Conexion::query()->whereNull('retirada_en')->exists();
    }

    public static function encolar(string $clave, string $tipo, Mensaje $mensaje, int $venceEnHoras = self::HORAS_DE_VIDA): bool
    {
        if (! self::activo()) {
            return false;
        }

        return Envio::query()->insertOrIgnore([
            'id' => Str::uuid()->toString(),
            'clave' => $clave,
            'tipo' => $tipo,
            'destino' => self::aMedias($mensaje->destino),
            'contenido' => Crypt::encryptString(json_encode($mensaje->comoDatos(), JSON_THROW_ON_ERROR)),
            'vence_en' => Carbon::now()->addHours($venceEnHoras)->toIso8601String(),
        ]) === 1;
    }

    private static function aMedias(string $correo): string
    {
        return Str::substr($correo, 0, 1).'***'.Str::substr($correo, (int) mb_strrpos($correo, '@'));
    }
}
