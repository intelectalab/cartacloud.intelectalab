<?php

namespace Pos\Api\Carta;

use Carbon\CarbonImmutable;
use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Pos\Api\Busqueda;
use Pos\Api\Motivo;
use Pos\Application\Carta\AdministrarPrecios;
use Pos\Application\Carta\Maestros;
use Pos\Infrastructure\Carta\ListaDePrecio;
use Pos\Infrastructure\Carta\Precio;

final class PreciosController
{
    private const array CANALES = ['salon', 'mostrador', 'para_llevar', 'delivery', 'marketplace', 'kiosco', 'qr_mesa', 'whatsapp', 'web', 'evento'];

    public function listas(Request $peticion): JsonResponse
    {
        $consulta = ListaDePrecio::query();
        Busqueda::aplicar($peticion, $consulta, ['nombre']);

        return Pagina::de($peticion, $consulta, new Orden('listas-precio', ['nombre' => 'asc']), self::presentarLista(...));
    }

    public function verLista(int $lista): JsonResponse
    {
        return new JsonResponse(self::presentarLista(ListaDePrecio::query()->findOrFail($lista)));
    }

    public function crearLista(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'canal' => ['nullable', Rule::in(self::CANALES)],
            'local_id' => ['nullable', 'integer:strict'],
        ]);

        return new JsonResponse(self::presentarLista(AdministrarPrecios::crearLista($datos)), 201);
    }

    public function editarLista(Request $peticion, int $lista): JsonResponse
    {
        $datos = $peticion->validate(['nombre' => ['sometimes', 'required', 'string', 'max:120']]);

        return new JsonResponse(self::presentarLista(Maestros::editar(ListaDePrecio::class, $lista, $datos)));
    }

    public function listar(Request $peticion, int $lista): JsonResponse
    {
        ListaDePrecio::query()->findOrFail($lista);
        $consulta = Precio::query()->where('lista_precio_id', $lista)->whereNull('anulado_en')
            ->when($peticion->filled('producto_id'), fn ($precios) => $precios->where('producto_id', $peticion->integer('producto_id')));

        return Pagina::de($peticion, $consulta, new Orden("precios-$lista", ['vigente_desde' => 'desc']), self::presentar(...));
    }

    public function crear(Request $peticion, int $lista): JsonResponse
    {
        $peticion->validate([
            'producto_id' => ['required', 'integer:strict'],
            'precio_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000'],
            'vigente_desde' => ['nullable', 'string', 'date_format:Y-m-d\TH:i:sP'],
        ]);
        $desde = $peticion->filled('vigente_desde') ? CarbonImmutable::parse($peticion->string('vigente_desde')->value()) : null;

        return new JsonResponse(self::presentar(AdministrarPrecios::crear($lista, $peticion->integer('producto_id'), $peticion->integer('precio_cent'), $desde)), 201);
    }

    public function anular(Request $peticion, int $precio): Response
    {
        AdministrarPrecios::anular($precio, Motivo::de($peticion));

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private static function presentarLista(ListaDePrecio $lista): array
    {
        return $lista->makeHidden('tenant_id')->attributesToArray();
    }

    /** @return array<string, mixed> */
    private static function presentar(Precio $precio): array
    {
        return [
            'id' => $precio->id,
            'lista_precio_id' => $precio->lista_precio_id,
            'producto_id' => $precio->producto_id,
            'precio_cent' => $precio->precio_cent,
            'vigente_desde' => $precio->vigente_desde->toIso8601String(),
            'programado' => $precio->vigente_desde->isFuture(),
        ];
    }
}
