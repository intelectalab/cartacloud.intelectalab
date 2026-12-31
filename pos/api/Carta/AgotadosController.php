<?php

namespace Pos\Api\Carta;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Application\Carta\AdministrarPrecios;
use Pos\Infrastructure\Carta\Agotado;

final class AgotadosController
{
    public function listar(Request $peticion): JsonResponse
    {
        $consulta = Agotado::query()->whereNull('hasta')
            ->when($peticion->filled('local_id'), fn ($agotados) => $agotados->where('local_id', $peticion->integer('local_id')));

        return Pagina::de($peticion, $consulta, new Orden('agotados', ['desde' => 'desc']), self::presentar(...));
    }

    public function marcar(Request $peticion): JsonResponse
    {
        $peticion->validate(['local_id' => ['required', 'integer:strict'], 'producto_id' => ['required', 'integer:strict']]);

        return new JsonResponse(self::presentar(AdministrarPrecios::marcarAgotado($peticion->integer('local_id'), $peticion->integer('producto_id'))), 201);
    }

    public function retirar(int $agotado): Response
    {
        AdministrarPrecios::retirarAgotado($agotado);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private static function presentar(Agotado $agotado): array
    {
        return ['id' => $agotado->id, 'local_id' => $agotado->local_id, 'producto_id' => $agotado->producto_id, 'desde' => $agotado->desde->toIso8601String()];
    }
}
