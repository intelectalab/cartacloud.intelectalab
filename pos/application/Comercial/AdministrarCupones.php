<?php

namespace Pos\Application\Comercial;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Pos\Application\Carta\Maestros;
use Pos\Infrastructure\Clientes\Cliente;
use Pos\Infrastructure\Comercial\Cupon;
use Pos\Infrastructure\Comercial\Promocion;
use Pos\Infrastructure\Comercial\UsosDePromociones;

final class AdministrarCupones
{
    private const string LETRAS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const int LARGO = 8;

    /** @return list<string> */
    public static function crear(int $promocionId, ?string $codigo, int $cantidad, ?int $usosMaximos): array
    {
        return DB::transaction(function () use ($promocionId, $codigo, $cantidad, $usosMaximos): array {
            $promocion = Promocion::query()->lockForUpdate()->findOrFail($promocionId);
            if (! $promocion->requiere_cupon) {
                throw ErrorComercial::PromocionSinCupon->problema();
            }
            if (! $promocion->activa) {
                throw ErrorComercial::PromocionArchivada->problema();
            }
            $codigos = $codigo === null ? self::nuevos($cantidad) : [self::limpiar($codigo)];
            if (Cupon::query()->whereIn('codigo', $codigos)->exists()) {
                throw $codigo === null ? Problema::de(CodigoDeError::ServicioNoDisponible) : ErrorComercial::CuponRepetido->problema();
            }
            Cupon::query()->insert(array_map(fn (string $nuevo): array => [
                'tenant_id' => Tenancy::actual(), 'promocion_id' => $promocionId, 'codigo' => $nuevo, 'usos_maximos' => $usosMaximos,
            ], $codigos));
            Maestros::anotar(AccionComercial::CrearCupones, $promocion, ['cantidad' => count($codigos), 'usos_maximos' => $usosMaximos]);

            return $codigos;
        });
    }

    public static function limpiar(string $codigo): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/', '', $codigo));
    }

    /** @return array{disponible: bool, motivo: string|null, mensaje: string|null, cupon_id: int|null, promocion_id: int|null, nombre: string|null} */
    public static function comprobar(string $codigo, ?int $clienteId, int $localId): array
    {
        if ($clienteId !== null && Cliente::query()->whereKey($clienteId)->doesntExist()) {
            throw Problema::de(CodigoDeError::RelacionInvalida);
        }
        $cupon = Cupon::query()->where('codigo', self::limpiar($codigo))->first();
        $promocion = $cupon === null ? null : Promocion::query()->whereKey($cupon->promocion_id)->firstOrFail();
        $motivo = $cupon === null ? 'no_existe' : self::impedimento($cupon, $promocion, $clienteId, $localId);

        return [
            'disponible' => $motivo === null,
            'motivo' => $motivo,
            'mensaje' => match ($motivo) {
                null => null,
                'no_existe' => 'No encontramos ese cupón. Revisa el código.',
                'archivado' => 'Este cupón ya no se acepta.',
                'otro_local' => 'Este cupón no vale en este local.',
                'no_empieza' => 'Este cupón todavía no empieza.',
                'vencido' => 'Este cupón ya venció.',
                'pide_cliente' => 'Elige al cliente para usar este cupón.',
                'cliente_sin_usos' => 'El cliente ya usó este cupón las veces permitidas.',
                default => 'Este cupón ya se usó las veces permitidas.',
            },
            'cupon_id' => $cupon?->id,
            'promocion_id' => $promocion?->id,
            'nombre' => $promocion?->nombre,
        ];
    }

    private static function impedimento(Cupon $cupon, Promocion $promocion, ?int $clienteId, int $localId): ?string
    {
        $locales = AdministrarPromociones::idsDe($promocion->getAttribute('locales'));
        $usos = UsosDePromociones::porPromocion([$promocion->id])[$promocion->id] ?? 0;

        return match (true) {
            ! $cupon->activo || ! $promocion->activa => 'archivado',
            $locales !== [] && ! in_array($localId, $locales, true) => 'otro_local',
            $promocion->desde->isFuture() => 'no_empieza',
            $promocion->hasta?->isPast() === true => 'vencido',
            $cupon->usos_maximos !== null && $cupon->usos >= $cupon->usos_maximos,
            $promocion->usos_maximos !== null && $usos >= $promocion->usos_maximos => 'sin_usos',
            $promocion->usos_por_cliente !== null && $clienteId === null => 'pide_cliente',
            $promocion->usos_por_cliente !== null && UsosDePromociones::delCliente($promocion->id, (int) $clienteId) >= $promocion->usos_por_cliente => 'cliente_sin_usos',
            default => null,
        };
    }

    /** @return list<string> */
    private static function nuevos(int $cantidad): array
    {
        $codigos = [];
        while (count($codigos) < $cantidad) {
            $codigo = '';
            for ($posicion = 0; $posicion < self::LARGO; $posicion++) {
                $codigo .= self::LETRAS[random_int(0, strlen(self::LETRAS) - 1)];
            }
            $codigos[$codigo] = true;
        }

        return array_map(strval(...), array_keys($codigos));
    }
}
