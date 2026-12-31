<?php

namespace Pos\Application\Carta;

use Carbon\CarbonImmutable;
use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Auth\PersonaActual;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Pos\Infrastructure\Carta\Agotado;
use Pos\Infrastructure\Carta\ListaDePrecio;
use Pos\Infrastructure\Carta\Precio;
use Pos\Infrastructure\Carta\Producto;

final class AdministrarPrecios
{
    /** @param  array<string, mixed>  $datos */
    public static function crearLista(array $datos): ListaDePrecio
    {
        return Maestros::crear(new ListaDePrecio($datos), function (ListaDePrecio $nueva): void {
            if (ListaDePrecio::query()->where('local_id', $nueva->local_id)->where('canal', $nueva->canal)->exists()) {
                throw ErrorDeCarta::ListaRepetida->problema();
            }
        });
    }

    public static function crear(int $listaId, int $productoId, int $precioCent, ?CarbonImmutable $desde): Precio
    {
        return DB::transaction(function () use ($listaId, $productoId, $precioCent, $desde): Precio {
            AdministrarCarta::activo(Producto::class, $productoId, 'activo');
            $ahora = CarbonImmutable::now();
            if ($desde !== null && $desde->lessThan($ahora)) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['vigente_desde' => 'Elige una fecha futura, o déjala vacía para que empiece ahora.']);
            }
            $precio = Precio::query()->create([
                'lista_precio_id' => $listaId, 'producto_id' => $productoId, 'precio_cent' => $precioCent,
                'vigente_desde' => ($desde ?? $ahora)->utc()->format('Y-m-d H:i:s.uP'),
            ]);
            Maestros::anotar(AccionDeCarta::CrearPrecio, $precio, ['lista_precio_id' => $listaId, 'producto_id' => $productoId, 'precio_cent' => $precioCent, 'vigente_desde' => $precio->vigente_desde->toIso8601String()]);

            return $precio;
        });
    }

    public static function anular(int $precioId, string $motivo): void
    {
        DB::transaction(function () use ($precioId, $motivo): void {
            $precio = Precio::query()->whereNull('anulado_en')->lockForUpdate()->findOrFail($precioId);
            if ($precio->vigente_desde->lessThanOrEqualTo(CarbonImmutable::now())) {
                throw ErrorDeCarta::PrecioVigente->problema();
            }
            Precio::query()->whereKey($precioId)->update(['anulado_en' => DB::raw('now()'), 'anulado_por' => PersonaActual::exigir(), 'anulado_motivo' => $motivo]);
            Maestros::anotar(AccionDeCarta::AnularPrecio, $precio, ['motivo' => $motivo]);
        });
    }

    /** @return Collection<int, Precio> */
    public static function vigentesDe(int $productoId): Collection
    {
        return Precio::query()->selectRaw('distinct on (lista_precio_id) precio.*')->where('producto_id', $productoId)
            ->whereNull('anulado_en')->where('vigente_desde', '<=', CarbonImmutable::now()->utc()->format('Y-m-d H:i:s.uP'))
            ->orderBy('lista_precio_id')->orderByDesc('vigente_desde')->get();
    }

    public static function marcarAgotado(int $localId, int $productoId): Agotado
    {
        return DB::transaction(function () use ($localId, $productoId): Agotado {
            AdministrarCarta::activo(Producto::class, $productoId, 'activo');
            $creados = Agotado::query()->insertOrIgnore(['tenant_id' => Tenancy::actual(), 'local_id' => $localId, 'producto_id' => $productoId, 'marcado_por' => PersonaActual::exigir()]);
            $agotado = Agotado::query()->where('local_id', $localId)->where('producto_id', $productoId)->whereNull('hasta')->firstOrFail();
            if ($creados === 1) {
                Maestros::anotar(AccionDeCarta::MarcarAgotado, $agotado, ['producto_id' => $productoId]);
            }

            return $agotado;
        });
    }

    public static function retirarAgotado(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $agotado = Agotado::query()->lockForUpdate()->findOrFail($id);
            if ($agotado->hasta === null) {
                Agotado::query()->whereKey($id)->update(['hasta' => DB::raw('now()')]);
                Maestros::anotar(AccionDeCarta::RetirarAgotado, $agotado, ['producto_id' => $agotado->producto_id]);
            }
        });
    }
}
