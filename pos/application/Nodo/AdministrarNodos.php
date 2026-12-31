<?php

namespace Pos\Application\Nodo;

use Core\Audit\Bitacora;
use Core\Auth\Acceso\Token;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pos\Application\Dispositivos\CodigoSecreto;
use Pos\Infrastructure\Configuracion\Impresora;
use Pos\Infrastructure\Nodo\CodigoDeNodo;
use Pos\Infrastructure\Nodo\Nodo;
use Pos\Infrastructure\Nodo\OrdenDelNodo;
use Pos\Infrastructure\Permisos\Local;
use SensitiveParameter;

final class AdministrarNodos
{
    /** @return array{codigo_enlace: string, vence_en: string} */
    public static function crearEnlace(int $localId): array
    {
        return DB::transaction(function () use ($localId): array {
            self::exigirLibre($localId);
            CodigoDeNodo::query()->where('local_id', $localId)->whereNull('usado_en')->whereNull('anulado_en')->update(['anulado_en' => DB::raw('now()')]);
            $codigo = CodigoSecreto::nuevo();
            $vence = Carbon::now('UTC')->addMinutes(config()->integer('nodo.minutos_de_enlace'));
            CodigoDeNodo::query()->create([
                'local_id' => $localId, 'codigo_hash' => $codigo->resumen(), 'creado_por' => PersonaActual::exigir(), 'vence_en' => $vence->toIso8601String(),
            ]);
            Bitacora::registrar(AccionDeNodo::CrearEnlace, 'local', $localId, localId: $localId);

            return ['codigo_enlace' => $codigo->texto(), 'vence_en' => $vence->toIso8601ZuluString()];
        });
    }

    /** @return array{nodo_id: string, token: string} */
    public static function registrar(#[SensitiveParameter] string $texto, string $version): array
    {
        $codigo = CodigoSecreto::leer($texto) ?? throw ErrorDeNodo::CodigoVencido->problema();
        Tenancy::fijar($codigo->empresaId);

        return DB::transaction(function () use ($codigo, $version): array {
            $enlace = CodigoDeNodo::vigentes()->where('codigo_hash', $codigo->resumen())->lockForUpdate()->first() ?? throw ErrorDeNodo::CodigoVencido->problema();
            self::exigirLibre($enlace->local_id);
            PersonaActual::fijar($enlace->creado_por);
            $id = (string) Str::uuid();
            $token = TokenDeNodo::nuevo($id);
            Nodo::query()->create([
                'id' => $id, 'local_id' => $enlace->local_id, 'token_hash' => Token::resumen($token), 'version' => $version, 'registrado_por' => $enlace->creado_por,
            ]);
            $enlace->update(['usado_en' => DB::raw('now()'), 'nodo_id' => $id]);
            Bitacora::registrar(AccionDeNodo::Registrar, 'nodo_local', $id, ['version' => $version], $enlace->local_id);

            return ['nodo_id' => $id, 'token' => $token];
        });
    }

    public static function retirar(string $id, string $motivo): void
    {
        DB::transaction(function () use ($id, $motivo): void {
            $nodo = Nodo::query()->lockForUpdate()->findOrFail($id);
            if ($nodo->revocado_en !== null) {
                throw ErrorDeNodo::YaRetirado->problema();
            }
            Nodo::query()->whereKey($id)->update(['revocado_en' => Carbon::now('UTC')->format('Y-m-d H:i:s.uP'), 'revocado_motivo' => $motivo]);
            Bitacora::registrar(AccionDeNodo::Retirar, 'nodo_local', $id, ['motivo' => $motivo], $nodo->local_id);
        });
    }

    public static function probarImpresora(int $impresoraId): OrdenDelNodo
    {
        return DB::transaction(function () use ($impresoraId): OrdenDelNodo {
            $impresora = Impresora::query()->where('activa', true)->findOrFail($impresoraId);
            $nodo = Nodo::query()->where('local_id', $impresora->local_id)->whereNull('revocado_en')->first();
            if ($nodo === null || ! $nodo->encendido()) {
                throw ErrorDeNodo::Apagado->problema();
            }
            $orden = OrdenDelNodo::query()->create([
                'id' => (string) Str::uuid(), 'nodo_id' => $nodo->id, 'impresora_id' => $impresora->id, 'tipo' => 'probar_impresora',
                'pedida_por' => PersonaActual::exigir(), 'pedida_en' => Carbon::now('UTC')->format('Y-m-d H:i:s.uP'),
            ]);
            Bitacora::registrar(AccionDeNodo::ProbarImpresora, 'impresora', $impresora->id, ['nombre' => $impresora->nombre], $impresora->local_id);

            return $orden;
        });
    }

    private static function exigirLibre(int $localId): void
    {
        Local::query()->whereKey($localId)->lock('for no key update')->firstOrFail();
        if (Nodo::query()->where('local_id', $localId)->whereNull('revocado_en')->exists()) {
            throw ErrorDeNodo::LocalConNodo->problema();
        }
    }
}
