<?php

namespace Pos\Api\Personal;

use Core\Api\Orden;
use Core\Api\Pagina;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Api\Motivo;
use Pos\Api\Periodo;
use Pos\Application\Personal\AdministrarPersonal;
use Pos\Domain\Personal\TipoDeMarcacion;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Permisos\Persona;
use Pos\Infrastructure\Personal\MarcacionGuardada;
use Pos\Infrastructure\Personal\MarcasDelPeriodo;

final readonly class MarcacionesController
{
    public function __construct(private AdministrarPersonal $personal) {}

    public function listar(Request $peticion): JsonResponse
    {
        $periodo = Periodo::de($peticion);
        $peticion->validate(['estado' => ['nullable', 'in:sin_pareja']]);
        $locales = Local::query()->when($periodo->localId !== null, fn ($suyos) => $suyos->whereKey($periodo->localId))->get();
        $solas = $locales->flatMap(fn (Local $local): array => MarcasDelPeriodo::de($local, $periodo->desde, $periodo->hasta)->sinPareja)->all();
        $consulta = MarcasDelPeriodo::listado($periodo->localId, $periodo->desde, $periodo->hasta)
            ->select(['marcacion.*', 'local.nombre as local'])
            ->selectSub(Persona::query()->select('nombre')->whereColumn('usuario.id', 'marcacion.usuario_id'), 'persona')
            ->selectSub(Persona::query()->select('nombre')->whereColumn('usuario.id', 'marcacion.registrada_por'), 'corrigio')
            ->when($peticion->filled('estado'), fn ($marcas) => $marcas->whereIn('marcacion.id', $solas));

        return Pagina::de($peticion, $consulta, new Orden('marcaciones', ['ocurrido_en' => 'desc']), fn (MarcacionGuardada $marca): array => [
            ...self::presentar($marca),
            ...$marca->only(['persona', 'local', 'corrigio']),
            'sin_pareja' => in_array($marca->id, $solas, true),
        ]);
    }

    public function crear(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'local_id' => ['required', 'integer:strict'],
            'usuario_id' => ['required', 'integer:strict'],
            'tipo' => ['required', 'in:entrada,salida'],
            'ocurrido_en' => ['required', 'date_format:Y-m-d\TH:i:sP'],
        ]);

        return new JsonResponse(self::presentar($this->personal->registrarMarca(
            $peticion->integer('local_id'),
            $peticion->integer('usuario_id'),
            TipoDeMarcacion::from($peticion->string('tipo')->value()),
            new DateTimeImmutable($peticion->string('ocurrido_en')->value()),
            Motivo::de($peticion),
        )), 201);
    }

    public function corregir(Request $peticion, string $marcacion): JsonResponse
    {
        $peticion->validate(['ocurrido_en' => ['required', 'date_format:Y-m-d\TH:i:sP']]);

        return new JsonResponse(self::presentar($this->personal->corregirMarca(
            $marcacion,
            new DateTimeImmutable($peticion->string('ocurrido_en')->value()),
            Motivo::de($peticion),
        )), 201);
    }

    public function anular(Request $peticion, string $marcacion): Response
    {
        $this->personal->anularMarca($marcacion, Motivo::de($peticion));

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private static function presentar(MarcacionGuardada $marca): array
    {
        return [
            ...$marca->only(['id', 'local_id', 'usuario_id', 'motivo']),
            'tipo' => $marca->tipo->value,
            'ocurrido_en' => $marca->ocurrido_en->toIso8601ZuluString(),
        ];
    }
}
