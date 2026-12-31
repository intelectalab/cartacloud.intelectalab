<?php

namespace Pos\Api\Cadena;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Api\EnUtc;
use Pos\Api\Periodo;
use Pos\Domain\Cadena\MomentoDeLista;
use Pos\Infrastructure\Cadena\Ejecucion;
use Pos\Infrastructure\Cadena\Plantilla;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Permisos\Local;

final class AuditoriasController
{
    public function __invoke(Request $peticion): JsonResponse
    {
        $periodo = Periodo::de($peticion);
        $datos = Local::query()->where('activo', true)->orderBy('nombre')->orderBy('id')->get(['id', 'nombre'])->map(function (Local $local) use ($periodo): array {
            $auditorias = Ejecucion::query()->where('local_id', $local->id)->whereNotNull('firmado_en')
                ->whereIn('plantilla_id', Plantilla::query()->select('id')->where('momento', MomentoDeLista::Auditoria->value));
            Calendario::enPeriodo($auditorias, 'firmado_en', $local->id, $periodo->desde, $periodo->hasta);
            $ultima = $auditorias->clone()->orderByDesc('firmado_en')->orderByDesc('id')->first();

            return [
                'local_id' => $local->id,
                'local' => $local->nombre,
                'auditorias' => $auditorias->count(),
                'puntaje_bp' => $ultima?->puntaje_bp,
                'firmada_en' => EnUtc::de($ultima?->firmado_en),
            ];
        });

        return new JsonResponse(['desde' => $periodo->desde, 'hasta' => $periodo->hasta, 'datos' => $datos->all()]);
    }
}
