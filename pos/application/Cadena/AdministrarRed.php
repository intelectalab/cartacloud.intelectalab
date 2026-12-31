<?php

namespace Pos\Application\Cadena;

use Closure;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Pos\Application\Dispositivos\CodigoSecreto;
use Pos\Infrastructure\Cadena\Contrato;
use Pos\Infrastructure\Cadena\Invitacion;
use Pos\Infrastructure\Cadena\InvitacionLeida;
use Pos\Infrastructure\Cadena\PuertaDeLaRed;
use Pos\Infrastructure\Cadena\Red;
use Pos\Infrastructure\Configuracion\Empresa;
use SensitiveParameter;

final class AdministrarRed
{
    /**
     * @param  array{nombre: string, ruc: string, regalia_bp: int, marketing_bp: int, desde: string}  $datos
     * @return array{codigo: string, vence_en: string}
     */
    public static function invitar(array $datos): array
    {
        return DB::transaction(function () use ($datos): array {
            if (Empresa::actual()->ruc === $datos['ruc']) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['ruc' => 'Ese es el RUC de tu propia empresa.']);
            }
            Invitacion::query()->where('ruc', $datos['ruc'])->whereNull('aceptada_en')->whereNull('anulada_en')->update(['anulada_en' => DB::raw('now()')]);
            $codigo = CodigoSecreto::nuevo();
            $vence = Carbon::now('UTC')->addDays(config()->integer('cadena.dias_de_invitacion'));
            $invitacion = Invitacion::query()->create([
                ...$datos, 'codigo_hash' => $codigo->resumen(), 'creada_por' => PersonaActual::exigir(), 'vence_en' => $vence->toIso8601String(),
            ]);
            Bitacora::registrar(AccionDeCadena::InvitarFranquicia, 'franquicia_invitacion', $invitacion->id, $datos);

            return ['codigo' => $codigo->texto(), 'vence_en' => $vence->toIso8601ZuluString()];
        });
    }

    public static function anularInvitacion(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $invitacion = Invitacion::query()->whereNull('aceptada_en')->lockForUpdate()->findOrFail($id);
            if ($invitacion->anulada_en === null) {
                Invitacion::query()->whereKey($id)->update(['anulada_en' => DB::raw('now()')]);
                Bitacora::registrar(AccionDeCadena::AnularInvitacion, 'franquicia_invitacion', $id, ['nombre' => $invitacion->nombre, 'ruc' => $invitacion->ruc]);
            }
        });
    }

    public static function leer(#[SensitiveParameter] string $texto): InvitacionLeida
    {
        [$codigo, $empresa] = [self::codigo($texto), Empresa::actual()];

        return PuertaDeLaRed::leerInvitacion($codigo->empresaId, $codigo->resumen(), $empresa->ruc)
            ?? throw ErrorDeCadena::CodigoDeFranquiciaInvalido->problema();
    }

    public static function unirse(#[SensitiveParameter] string $texto, bool $comparte): Contrato
    {
        return DB::transaction(function () use ($texto, $comparte): Contrato {
            $empresa = Empresa::query()->lockForUpdate()->findOrFail(Empresa::actual()->id);
            if (Contrato::query()->whereNull('terminado_en')->exists()) {
                throw ErrorDeCadena::YaTieneMarca->problema();
            }
            $codigo = self::codigo($texto);
            $invitacion = self::leer($texto);
            $contrato = Contrato::query()->create([
                'matriz_empresa_id' => $invitacion->matrizId, 'matriz_nombre' => $invitacion->marca,
                'comparte_reportes' => $comparte, 'aceptado_por' => PersonaActual::exigir(),
            ]);
            if (! PuertaDeLaRed::unir($codigo->empresaId, $codigo->resumen(), $empresa, $comparte, AccionDeCadena::UnirFranquicia)) {
                throw ErrorDeCadena::CodigoDeFranquiciaInvalido->problema();
            }
            Bitacora::registrar(AccionDeCadena::UnirFranquicia, 'franquicia', $contrato->id, ['nombre' => $contrato->matriz_nombre, 'comparte_reportes' => $comparte]);

            return $contrato->refresh();
        });
    }

    public static function compartir(bool $comparte): void
    {
        self::enElContrato(function (Contrato $contrato) use ($comparte): void {
            if ($contrato->comparte_reportes === $comparte) {
                return;
            }
            $contrato->update(['comparte_reportes' => $comparte]);
            PuertaDeLaRed::avisarSiComparte($contrato, $comparte, AccionDeCadena::CompartirVentas);
            Bitacora::registrar(AccionDeCadena::CompartirVentas, 'franquicia', $contrato->id, ['comparte_reportes' => $comparte]);
        });
    }

    public static function dejarLaMarca(string $motivo): void
    {
        self::enElContrato(function (Contrato $contrato) use ($motivo): void {
            PuertaDeLaRed::terminarEnLaMatriz($contrato, $motivo, AccionDeCadena::TerminarFranquicia);
            Contrato::query()->whereKey($contrato->id)->update(['terminado_en' => DB::raw('now()'), 'terminado_motivo' => $motivo]);
            Bitacora::registrar(AccionDeCadena::TerminarFranquicia, 'franquicia', $contrato->id, ['motivo' => $motivo]);
        });
    }

    /** @param  array<string, mixed>  $datos */
    public static function editar(int $id, array $datos): Red
    {
        return DB::transaction(function () use ($id, $datos): Red {
            $red = self::vigente($id);
            $red->fill($datos);
            $cambios = $red->getDirty();
            if ($cambios !== []) {
                $antes = array_intersect_key($red->getRawOriginal(), $cambios);
                $red->save();
                Bitacora::registrar(AccionDeCadena::EditarFranquicia, 'franquicia', $red->id, ['antes' => $antes, 'despues' => $cambios]);
            }

            return $red;
        });
    }

    public static function terminar(int $id, string $motivo): void
    {
        DB::transaction(function () use ($id, $motivo): void {
            $red = self::vigente($id);
            PuertaDeLaRed::terminarEnElFranquiciado($red, $motivo, AccionDeCadena::TerminarFranquicia);
            Red::query()->whereKey($id)->update(['terminada_en' => DB::raw('now()'), 'terminada_motivo' => $motivo]);
            Bitacora::registrar(AccionDeCadena::TerminarFranquicia, 'franquicia', $id, ['nombre' => $red->nombre, 'motivo' => $motivo]);
        });
    }

    public static function vigente(int $id): Red
    {
        $red = Red::query()->lockForUpdate()->findOrFail($id);

        return $red->terminada_en === null ? $red : throw ErrorDeCadena::FranquiciaTerminada->problema();
    }

    public static function contrato(): Contrato
    {
        return Contrato::query()->whereNull('terminado_en')->first() ?? throw ErrorDeCadena::SinMarca->problema();
    }

    /** @param  Closure(Contrato): void  $accion */
    private static function enElContrato(Closure $accion): void
    {
        DB::transaction(fn () => $accion(Contrato::query()->whereNull('terminado_en')->lockForUpdate()->first() ?? throw ErrorDeCadena::SinMarca->problema()));
    }

    private static function codigo(#[SensitiveParameter] string $texto): CodigoSecreto
    {
        return CodigoSecreto::leer($texto) ?? throw ErrorDeCadena::CodigoDeFranquiciaInvalido->problema();
    }
}
