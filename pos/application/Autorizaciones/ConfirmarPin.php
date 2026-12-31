<?php

namespace Pos\Application\Autorizaciones;

use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use Illuminate\Support\Str;
use Pos\Infrastructure\Permisos\Persona;
use Pos\Infrastructure\Permisos\PinGuardado;
use SensitiveParameter;

final class ConfirmarPin
{
    public function deQuienEs(string $usuario, #[SensitiveParameter] string $pin, string $objetoTipo, string $objetoId, int $localId): int
    {
        $usuario = Str::lower(trim($usuario));
        $intentos = new IntentosDePin($usuario, PersonaActual::exigir());
        $intentos->contar();
        $candidatas = Persona::query()->where('activo', true)->whereRaw('lower(btrim(usuario_pos)) = ?', [$usuario])->limit(2)->get();
        $persona = $candidatas->count() === 1 ? $candidatas->first() : null;
        if (! PinGuardado::coincide($persona, $pin) || $persona === null) {
            Bitacora::registrar(AccionDeAutorizacion::FallarPin, $objetoTipo, $objetoId, ['usuario_id' => $persona?->id], $localId);
            throw ErrorDeAutorizacion::PinIncorrecto->problema();
        }
        $intentos->olvidar();

        return $persona->id;
    }
}
