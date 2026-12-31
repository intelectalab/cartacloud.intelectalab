<?php

namespace Pos\Api\Cadena;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Api\Busqueda;
use Pos\Api\Periodo;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Cadena\CumplimientoDeListas;
use Pos\Infrastructure\Cadena\Plantilla;

final readonly class CumplimientoController
{
    public function __construct(private Alcance $alcance) {}

    public function __invoke(Request $peticion): JsonResponse
    {
        $locales = $this->alcance->locales($peticion, Capacidad::TurnoCerrar, Capacidad::ReporteOperativo);
        $peticion->validate(['momento' => ['nullable', 'in:apertura,cierre,auditoria'], 'plantilla_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/']]);
        $periodo = Periodo::de($peticion);
        $plantillas = Plantilla::query();
        if ($peticion->filled('plantilla_id')) {
            $plantillas->whereKey($peticion->integer('plantilla_id'));
        }
        if ($peticion->filled('momento')) {
            $plantillas->where('momento', $peticion->string('momento')->value());
        }
        Busqueda::aplicar($peticion, $plantillas, ['nombre']);

        return new JsonResponse(['desde' => $periodo->desde, 'hasta' => $periodo->hasta, ...CumplimientoDeListas::de($plantillas, $locales, $periodo->desde, $periodo->hasta)]);
    }
}
