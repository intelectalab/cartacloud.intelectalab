<?php

namespace Pos\Infrastructure\Cadena;

use BackedEnum;
use Closure;
use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Reportes\TotalesDeVenta;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Reportes\Periodo;
use Pos\Infrastructure\Reportes\VentasDelPeriodo;

final class PuertaDeLaRed
{
    public static function leerInvitacion(int $matrizId, string $codigoHash, string $ruc): ?InvitacionLeida
    {
        if ($matrizId === Tenancy::actual()) {
            return null;
        }

        return self::enOtraEmpresa($matrizId, function () use ($matrizId, $codigoHash, $ruc): ?InvitacionLeida {
            $invitacion = self::pendiente($codigoHash, $ruc)->first();
            $matriz = Empresa::query()->find($matrizId);

            return $invitacion === null || $matriz === null ? null : new InvitacionLeida(
                $matrizId,
                $matriz->nombre_comercial ?? $matriz->razon_social,
                $invitacion->regalia_bp,
                $invitacion->marketing_bp,
                $invitacion->desde,
                $invitacion->vence_en,
            );
        });
    }

    public static function unir(int $matrizId, string $codigoHash, Empresa $franquiciado, bool $comparte, BackedEnum $accion): bool
    {
        return self::enOtraEmpresa($matrizId, function () use ($codigoHash, $franquiciado, $comparte, $accion): bool {
            $invitacion = self::pendiente($codigoHash, $franquiciado->ruc)->lockForUpdate()->first();
            if ($invitacion === null) {
                return false;
            }
            $red = Red::query()->updateOrCreate(['franquiciado_empresa_id' => $franquiciado->id], [
                'nombre' => $invitacion->nombre, 'ruc' => $franquiciado->ruc, 'razon_social' => $franquiciado->razon_social,
                'regalia_bp' => $invitacion->regalia_bp, 'marketing_bp' => $invitacion->marketing_bp, 'desde' => $invitacion->desde,
                'comparte_reportes' => $comparte, 'terminada_en' => null, 'terminada_motivo' => null,
            ]);
            Invitacion::query()->whereKey($invitacion->id)->update(['aceptada_en' => DB::raw('now()')]);
            Bitacora::registrar($accion, 'franquicia', $red->id, ['nombre' => $red->nombre, 'comparte_reportes' => $comparte]);

            return true;
        });
    }

    public static function ventasDe(Red $red, string $desde, string $hasta): ?TotalesDeVenta
    {
        $matrizId = Tenancy::actual();
        if ($red->terminada_en !== null) {
            return null;
        }

        return self::enOtraEmpresa($red->franquiciado_empresa_id, fn (): ?TotalesDeVenta => self::contratoCon($matrizId)->where('comparte_reportes', true)->exists()
            ? VentasDelPeriodo::de(new Periodo(null, $desde, $hasta))->total()
            : null);
    }

    public static function terminosDe(Contrato $contrato): ?Red
    {
        $franquiciadoId = Tenancy::actual();

        return self::enOtraEmpresa($contrato->matriz_empresa_id, fn (): ?Red => self::redCon($franquiciadoId)->first());
    }

    public static function cartaDe(Contrato $contrato): ?CartaRecibida
    {
        $franquiciadoId = Tenancy::actual();

        return self::enOtraEmpresa($contrato->matriz_empresa_id, function () use ($franquiciadoId): ?CartaRecibida {
            $red = self::redCon($franquiciadoId)->first();
            $carta = $red === null ? null : CartaPublicada::query()->orderByDesc('numero')->first();
            if ($red === null || $carta === null) {
                return null;
            }
            $excepciones = [];
            foreach (Excepcion::query()->where('red_id', $red->id)->whereNull('retirada_en')->get() as $excepcion) {
                $excepciones[$excepcion->producto_id] = ['tipo' => $excepcion->tipo, 'precio_cent' => $excepcion->precio_cent];
            }

            return new CartaRecibida($carta->numero, $carta->publicada_en, $carta->contenido, $excepciones);
        });
    }

    public static function avisarSiComparte(Contrato $contrato, bool $comparte, BackedEnum $accion): void
    {
        self::cambiarLaRed($contrato, ['comparte_reportes' => $comparte], $accion, ['comparte_reportes' => $comparte]);
    }

    public static function terminarEnLaMatriz(Contrato $contrato, string $motivo, BackedEnum $accion): void
    {
        self::cambiarLaRed($contrato, ['terminada_en' => DB::raw('now()'), 'terminada_motivo' => $motivo], $accion, ['motivo' => $motivo]);
    }

    public static function terminarEnElFranquiciado(Red $red, string $motivo, BackedEnum $accion): void
    {
        $matrizId = Tenancy::actual();
        self::enOtraEmpresa($red->franquiciado_empresa_id, function () use ($matrizId, $motivo, $accion): void {
            $contrato = self::contratoCon($matrizId)->lockForUpdate()->first();
            if ($contrato !== null) {
                Contrato::query()->whereKey($contrato->id)->update(['terminado_en' => DB::raw('now()'), 'terminado_motivo' => $motivo]);
                Bitacora::registrar($accion, 'franquicia', $contrato->id, ['motivo' => $motivo]);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @param  array<string, mixed>  $detalle
     */
    private static function cambiarLaRed(Contrato $contrato, array $cambios, BackedEnum $accion, array $detalle): void
    {
        $franquiciadoId = Tenancy::actual();
        self::enOtraEmpresa($contrato->matriz_empresa_id, function () use ($franquiciadoId, $cambios, $accion, $detalle): void {
            $red = self::redCon($franquiciadoId)->lockForUpdate()->first();
            if ($red !== null) {
                Red::query()->whereKey($red->id)->update($cambios);
                Bitacora::registrar($accion, 'franquicia', $red->id, ['nombre' => $red->nombre, ...$detalle]);
            }
        });
    }

    /** @return Builder<Invitacion> */
    private static function pendiente(string $codigoHash, string $ruc): Builder
    {
        return Invitacion::query()->where('codigo_hash', $codigoHash)->where('ruc', $ruc)
            ->whereNull('aceptada_en')->whereNull('anulada_en')->whereRaw('vence_en > now()');
    }

    /** @return Builder<Contrato> */
    private static function contratoCon(int $matrizId): Builder
    {
        return Contrato::query()->where('matriz_empresa_id', $matrizId)->whereNull('terminado_en');
    }

    /** @return Builder<Red> */
    private static function redCon(int $franquiciadoId): Builder
    {
        return Red::query()->where('franquiciado_empresa_id', $franquiciadoId)->whereNull('terminada_en');
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $accion
     * @return T
     */
    private static function enOtraEmpresa(int $empresaId, Closure $accion): mixed
    {
        $persona = PersonaActual::id();
        PersonaActual::olvidar();
        try {
            return Tenancy::ejecutarComo($empresaId, $accion);
        } finally {
            if ($persona !== null) {
                PersonaActual::fijar($persona);
            }
        }
    }
}
