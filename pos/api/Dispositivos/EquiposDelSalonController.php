<?php

namespace Pos\Api\Dispositivos;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Pos\Api\Busqueda;
use Pos\Application\Dispositivos\AdministrarEquiposDelSalon;
use Pos\Domain\Dispositivos\ModoDeSalon;
use Pos\Infrastructure\Dispositivos\Dispositivo;
use Pos\Infrastructure\Permisos\Local;

final class EquiposDelSalonController
{
    public function listar(Request $peticion): JsonResponse
    {
        $consulta = Dispositivo::query()->whereNull('caja_id')->whereNull('revocado_en')
            ->select('dispositivo.*')
            ->selectSub(Local::query()->select('nombre')->whereColumn('local.id', 'dispositivo.local_id'), 'local')
            ->when($peticion->filled('local_id'), fn ($equipos) => $equipos->where('local_id', $peticion->integer('local_id')));
        Busqueda::aplicar($peticion, $consulta, ['nombre']);

        return Pagina::de($peticion, $consulta, new Orden('equipos_salon', ['nombre' => 'asc']), fn (Dispositivo $equipo): array => [
            ...$equipo->only(['id', 'nombre', 'modo', 'local_id', 'local', 'desfase_ms', 'version_app']),
            'registrado_en' => $equipo->registrado_en->toIso8601String(),
            'ultimo_contacto' => $equipo->ultimo_contacto?->toIso8601String(),
        ]);
    }

    public function crearEnlace(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'local_id' => ['required', 'integer:strict'],
            'modo' => ['required', Rule::enum(ModoDeSalon::class)],
        ]);

        return new JsonResponse(AdministrarEquiposDelSalon::crearEnlace(
            $peticion->integer('local_id'), ModoDeSalon::from($peticion->string('modo')->value()),
        ), 201);
    }

    public function revocar(Request $peticion, string $dispositivo): Response
    {
        $peticion->validate(['motivo' => ['required', 'string', 'min:10', 'max:200']]);
        AdministrarEquiposDelSalon::revocar($dispositivo, $peticion->string('motivo')->value());

        return response()->noContent();
    }
}
