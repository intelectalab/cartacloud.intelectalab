<?php

namespace Pos\Api\Cadena;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Api\Costeo\Nombres;
use Pos\Api\EnUtc;
use Pos\Api\Motivo;
use Pos\Application\Cadena\PublicarCarta;
use Pos\Infrastructure\Cadena\Excepcion;
use Pos\Infrastructure\Cadena\Red;
use Pos\Infrastructure\Carta\Producto;

final class CartaMaestraController
{
    public function ver(): JsonResponse
    {
        $ultima = PublicarCarta::ultima();

        return new JsonResponse([
            'hay_cambios' => PublicarCarta::hayCambios(),
            'publicada' => $ultima === null ? null : [
                'numero' => $ultima->numero,
                'publicada_en' => EnUtc::de($ultima->publicada_en),
                'categorias' => count($ultima->contenido['categorias']),
                'platos' => count($ultima->contenido['productos']),
            ],
        ]);
    }

    public function publicar(): JsonResponse
    {
        return new JsonResponse(['numero' => PublicarCarta::publicar()->numero], 201);
    }

    public function excepciones(Request $peticion, int $franquicia): JsonResponse
    {
        $peticion->validate(['tipo' => ['nullable', 'in:precio,no_se_ofrece']]);
        Red::query()->findOrFail($franquicia);
        $consulta = Nombres::agregar(Excepcion::query(), 'producto_id', Producto::query())->where('red_id', $franquicia)->whereNull('retirada_en')
            ->when($peticion->filled('tipo'), fn (Builder $una) => $una->where('tipo', $peticion->string('tipo')->value()));
        Filtros::porDia($peticion, $consulta, 'autorizada_en');
        Filtros::porTexto($peticion, $consulta, [], ['producto_id' => Producto::query()]);

        return Pagina::de($peticion, $consulta, new Orden("excepciones-$franquicia", ['autorizada_en' => 'desc'], 'id'), fn (Excepcion $una): array => [
            ...$una->only(['id', 'producto_id', 'tipo', 'precio_cent']),
            'producto' => $una->getAttribute('nombre_de_producto_id'),
            'autorizada_en' => EnUtc::de($una->autorizada_en),
        ]);
    }

    public function autorizar(Request $peticion, int $franquicia): JsonResponse
    {
        $peticion->validate([
            'producto_id' => ['required', 'integer:strict', 'min:1'],
            'tipo' => ['required', 'in:precio,no_se_ofrece'],
            'precio_cent' => ['required_if:tipo,precio', 'nullable', 'integer:strict', 'min:0', 'max:100000000'],
        ]);

        return new JsonResponse(['id' => PublicarCarta::autorizarExcepcion(
            $franquicia,
            $peticion->integer('producto_id'),
            $peticion->string('tipo')->value(),
            $peticion->string('tipo')->value() === 'precio' ? $peticion->integer('precio_cent') : null,
        )->id], 201);
    }

    public function retirar(Request $peticion, int $excepcion): Response
    {
        PublicarCarta::retirarExcepcion($excepcion, Motivo::de($peticion));

        return response()->noContent();
    }
}
