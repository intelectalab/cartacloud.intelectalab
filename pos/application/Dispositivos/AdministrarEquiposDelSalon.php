<?php

namespace Pos\Application\Dispositivos;

use Core\Audit\Bitacora;
use Core\Auth\Acceso\Token;
use Core\Auth\PersonaActual;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Domain\Dispositivos\ModoDeSalon;
use Pos\Infrastructure\Dispositivos\CodigoDeEnlace;
use Pos\Infrastructure\Dispositivos\Dispositivo;
use Pos\Infrastructure\Permisos\Local;

final class AdministrarEquiposDelSalon
{
    /** @return array{codigo_enlace: string, vence_en: string} */
    public static function crearEnlace(int $localId, ModoDeSalon $modo): array
    {
        return DB::transaction(function () use ($localId, $modo): array {
            $codigo = CodigoSecreto::nuevo();
            $vence = Carbon::now('UTC')->addMinutes(config()->integer('dispositivos.minutos_de_enlace'));
            CodigoDeEnlace::query()->create([
                'local_id' => $localId, 'modo' => $modo->value, 'codigo_hash' => $codigo->resumen(),
                'creado_por' => PersonaActual::exigir(), 'vence_en' => $vence->toIso8601String(),
            ]);
            Bitacora::registrar(AccionDeDispositivos::CrearEnlace, 'local', $localId, ['modo' => $modo->value], $localId);

            return ['codigo_enlace' => $codigo->texto(), 'vence_en' => $vence->toIso8601ZuluString()];
        });
    }

    public static function registrar(CodigoDeEnlace $enlace, string $nombre, ?string $version): EquipoRegistrado
    {
        PersonaActual::fijar($enlace->creado_por);
        $local = Local::query()->findOrFail($enlace->local_id);
        $id = (string) Str::uuid();
        $token = TokenDeDispositivo::nuevo($id);
        $dispositivo = Dispositivo::query()->create([
            'id' => $id, 'local_id' => $local->id, 'caja_id' => null, 'nombre' => trim($nombre), 'version_app' => $version,
            'modo' => $enlace->modo, 'token_hash' => Token::resumen($token), 'registrado_por' => $enlace->creado_por,
        ]);
        $enlace->update(['usado_en' => DB::raw('now()'), 'dispositivo_id' => $id]);
        Bitacora::registrar(AccionDeDispositivos::Registrar, 'dispositivo', $id, ['nombre' => $dispositivo->nombre, 'modo' => $enlace->modo], $local->id);

        return new EquipoRegistrado($dispositivo, $token);
    }

    public static function revocar(string $id, string $motivo): void
    {
        DB::transaction(function () use ($id, $motivo): void {
            $dispositivo = Dispositivo::query()->whereNull('caja_id')->lockForUpdate()->findOrFail($id);
            if ($dispositivo->revocado_en !== null) {
                throw ErrorDeDispositivos::EquipoYaRevocado->problema();
            }
            Dispositivo::query()->whereKey($id)->update(['revocado_en' => Carbon::now('UTC')->format('Y-m-d H:i:s.uP'), 'revocado_motivo' => $motivo]);
            Bitacora::registrar(AccionDeDispositivos::Revocar, 'dispositivo', $id, [
                'nombre' => $dispositivo->nombre, 'modo' => $dispositivo->modo, 'motivo' => $motivo,
            ], $dispositivo->local_id);
        });
    }
}
