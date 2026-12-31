<?php

namespace Pos\Application\Cadena;

use Core\Audit\Bitacora;
use Core\Auth\PersonaActual;
use Illuminate\Support\Facades\DB;
use Pos\Application\Carta\AdministrarCarta;
use Pos\Infrastructure\Cadena\CartaPropia;
use Pos\Infrastructure\Cadena\CartaPublicada;
use Pos\Infrastructure\Cadena\Excepcion;
use Pos\Infrastructure\Carta\Producto;
use Pos\Infrastructure\Configuracion\Empresa;

final class PublicarCarta
{
    public static function ultima(): ?CartaPublicada
    {
        return CartaPublicada::query()->orderByDesc('numero')->first();
    }

    public static function hayCambios(): bool
    {
        $ultima = self::ultima();

        return $ultima === null || $ultima->contenido != CartaPropia::leer();
    }

    public static function publicar(): CartaPublicada
    {
        return DB::transaction(function (): CartaPublicada {
            Empresa::query()->whereKey(Empresa::actual()->id)->lockForUpdate()->first();
            $contenido = CartaPropia::leer();
            if ($contenido['productos'] === []) {
                throw ErrorDeCadena::CartaSinPlatos->problema();
            }
            $ultima = self::ultima();
            if ($ultima !== null && $ultima->contenido == $contenido) {
                return $ultima;
            }
            $carta = CartaPublicada::query()->create(['numero' => ($ultima->numero ?? 0) + 1, 'contenido' => $contenido, 'publicada_por' => PersonaActual::exigir()]);
            Bitacora::registrar(AccionDeCadena::PublicarCarta, 'carta_maestra', $carta->id, ['numero' => $carta->numero, 'platos' => count($contenido['productos'])]);

            return $carta->refresh();
        });
    }

    public static function autorizarExcepcion(int $redId, int $productoId, string $tipo, ?int $precioCent): Excepcion
    {
        return DB::transaction(function () use ($redId, $productoId, $tipo, $precioCent): Excepcion {
            $red = AdministrarRed::vigente($redId);
            AdministrarCarta::activo(Producto::class, $productoId, 'activo');
            if (Excepcion::query()->where('red_id', $redId)->where('producto_id', $productoId)->whereNull('retirada_en')->exists()) {
                throw ErrorDeCadena::ExcepcionRepetida->problema();
            }
            $excepcion = Excepcion::query()->create(['red_id' => $redId, 'producto_id' => $productoId, 'tipo' => $tipo, 'precio_cent' => $precioCent, 'autorizada_por' => PersonaActual::exigir()]);
            Bitacora::registrar(AccionDeCadena::AutorizarExcepcion, 'carta_maestra_excepcion', $excepcion->id, ['nombre' => $red->nombre, 'producto_id' => $productoId, 'tipo' => $tipo, 'precio_cent' => $precioCent]);

            return $excepcion->refresh();
        });
    }

    public static function retirarExcepcion(int $id, string $motivo): void
    {
        DB::transaction(function () use ($id, $motivo): void {
            $excepcion = Excepcion::query()->whereNull('retirada_en')->lockForUpdate()->findOrFail($id);
            Excepcion::query()->whereKey($id)->update(['retirada_en' => DB::raw('now()'), 'retirada_por' => PersonaActual::exigir(), 'retirada_motivo' => $motivo]);
            Bitacora::registrar(AccionDeCadena::RetirarExcepcion, 'carta_maestra_excepcion', $id, ['producto_id' => $excepcion->producto_id, 'motivo' => $motivo]);
        });
    }
}
