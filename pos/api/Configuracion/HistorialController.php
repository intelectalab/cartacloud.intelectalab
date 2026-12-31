<?php

namespace Pos\Api\Configuracion;

use Core\Api\Orden;
use Core\Api\Pagina;
use Core\Audit\Historial;
use Core\Audit\RegistroDeBitacora;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Pos\Api\Busqueda;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Permisos\Persona;

final class HistorialController
{
    public function __invoke(Request $peticion): JsonResponse
    {
        $consulta = Historial::consulta();
        $consulta->selectSub(Persona::query()->select('nombre')->whereColumn('usuario.id', $consulta->qualifyColumn('usuario_id')), 'persona')
            ->selectSub(Local::query()->select('nombre')->whereColumn('local.id', $consulta->qualifyColumn('local_id')), 'local')
            ->when($peticion->filled('local_id'), fn ($filas) => $filas->where('local_id', $peticion->integer('local_id')));
        if ($peticion->filled('q')) {
            $personas = Persona::query()->select('id');
            Busqueda::aplicar($peticion, $personas, ['nombre']);
            $consulta->whereIn('usuario_id', $personas);
        }

        return Pagina::de($peticion, $consulta, new Orden('historial', ['creado_en' => 'desc']), fn (RegistroDeBitacora $fila): array => [
            ...$fila->only(['id', 'accion', 'objeto_tipo', 'persona', 'local']),
            'creado_en' => Carbon::parse($fila->getRawOriginal('creado_en'))->toIso8601String(),
        ]);
    }
}
