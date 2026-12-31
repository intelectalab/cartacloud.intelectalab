<?php

namespace Pos\Api\Nodo;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Pos\Api\Busqueda;
use Pos\Application\Nodo\AdministrarNodos;
use Pos\Infrastructure\Configuracion\Impresora;
use Pos\Infrastructure\Nodo\LocalConNodo;
use Pos\Infrastructure\Nodo\Nodo;
use Pos\Infrastructure\Nodo\OrdenDelNodo;

final class NodosController
{
    public function listar(Request $peticion): JsonResponse
    {
        $consulta = LocalConNodo::query()->with(['nodo', 'codigo', 'impresoras'])->where('activo', true)
            ->when($peticion->filled('local_id'), fn ($locales) => $locales->whereKey($peticion->integer('local_id')));
        Busqueda::aplicar($peticion, $consulta, ['nombre']);

        return Pagina::de($peticion, $consulta, new Orden('nodos', ['nombre' => 'asc']), fn (LocalConNodo $local): array => [
            'local_id' => $local->id,
            'local' => $local->nombre,
            'nodo' => $local->nodo === null ? null : self::presentar($local->nodo, $local),
            'codigo_vence_en' => $local->codigo === null ? null : Carbon::parse($local->codigo->vence_en)->toIso8601String(),
        ]);
    }

    public function crearEnlace(Request $peticion): JsonResponse
    {
        $peticion->validate(['local_id' => ['required', 'integer:strict']]);

        return new JsonResponse(AdministrarNodos::crearEnlace($peticion->integer('local_id')), 201);
    }

    public function retirar(Request $peticion, string $nodo): Response
    {
        $peticion->validate(['motivo' => ['required', 'string', 'min:10', 'max:200']]);
        AdministrarNodos::retirar($nodo, $peticion->string('motivo')->value());

        return response()->noContent();
    }

    public function probar(int $impresora): JsonResponse
    {
        return new JsonResponse(self::prueba(AdministrarNodos::probarImpresora($impresora)), 201);
    }

    public function verPrueba(int $impresora): JsonResponse
    {
        $orden = OrdenDelNodo::query()->where('impresora_id', $impresora)->orderByDesc('pedida_en')->first();

        return new JsonResponse(['prueba' => $orden === null ? null : self::prueba($orden)]);
    }

    /** @return array<string, mixed> */
    private static function prueba(OrdenDelNodo $orden): array
    {
        $estado = $orden->estado ?? ($orden->vencida() ? 'sin_respuesta' : 'pendiente');

        return ['orden_id' => $orden->id, 'estado' => $estado, 'detalle' => $orden->detalle, 'pedida_en' => $orden->pedida_en->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private static function presentar(Nodo $nodo, LocalConNodo $local): array
    {
        $estados = array_column($nodo->impresoras, 'estado', 'id');

        return [
            ...$nodo->only(['id', 'version', 'ip_local', 'impresoras_del_sistema']),
            'encendido' => $nodo->encendido(),
            'registrado_en' => $nodo->registrado_en->toIso8601String(),
            'ultimo_contacto' => $nodo->ultimo_contacto?->toIso8601String(),
            'impresoras' => array_values($local->impresoras->map(fn (Impresora $impresora): array => [
                'id' => $impresora->id, 'nombre' => $impresora->nombre, 'estado' => $estados[$impresora->id] ?? 'sin_comprobar',
            ])->all()),
        ];
    }
}
