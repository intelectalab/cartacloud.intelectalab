<?php

namespace Pos\Api\Sincronizacion;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Api\EnUtc;
use Pos\Api\Rangos;
use Pos\Api\Reportes\PeriodoPedido;
use Pos\Application\Sincronizacion\ResolverRevision;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Sincronizacion\Revision;
use Pos\Infrastructure\Sincronizacion\RevisionesGuardadas;

final readonly class RevisionesController
{
    public function __construct(private RevisionesGuardadas $revisiones, private ResolverRevision $resolver) {}

    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'estado' => ['nullable', 'in:pendiente,resuelta'],
            'tipo' => ['nullable', 'string', 'max:40'],
            'caja_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $consulta = $this->revisiones->listado(PeriodoPedido::local($peticion))
            ->when($peticion->filled('estado'), fn (Builder $filas) => $peticion->string('estado')->value() === 'pendiente'
                ? $filas->whereNull('resuelto_en') : $filas->whereNotNull('resuelto_en'))
            ->when($peticion->filled('caja_id'), fn (Builder $filas) => $filas->whereRaw(RevisionesGuardadas::CAJA.' = ?', [$peticion->integer('caja_id')]));
        Rangos::iguales($peticion, $consulta, ['tipo']);
        Calendario::enPeriodo($consulta, 'creado_en', PeriodoPedido::local($peticion), $peticion->input('desde'), $peticion->input('hasta'));

        return Pagina::de($peticion, $consulta, new Orden('revisiones', ['creado_en' => 'desc']), self::presentar(...));
    }

    public function resumen(Request $peticion): JsonResponse
    {
        $porTipo = $this->revisiones->pendientesPorTipo(PeriodoPedido::local($peticion));

        return new JsonResponse(['pendientes' => array_sum($porTipo), 'por_tipo' => (object) $porTipo]);
    }

    public function ver(int $revision): JsonResponse
    {
        $guardada = $this->revisiones->listado(null)->findOrFail($revision);
        $contexto = $this->revisiones->contexto($guardada);

        return new JsonResponse([
            ...self::presentar($guardada),
            'que_hacer' => RevisionesGuardadas::explicar($guardada)->queHacer,
            ...$contexto,
            'venta' => $contexto['venta'] === null ? null : [...$contexto['venta'], 'cobrada_en' => EnUtc::de($contexto['venta']['cobrada_en'])],
        ]);
    }

    public function resolver(Request $peticion, int $revision): JsonResponse
    {
        $peticion->validate(['nota' => ['required', 'string', 'max:500']]);
        $this->resolver->resolver($revision, $peticion->string('nota')->value());

        return $this->ver($revision);
    }

    /** @return array<string, mixed> */
    private static function presentar(Revision $revision): array
    {
        $explicacion = RevisionesGuardadas::explicar($revision);

        return [
            ...$revision->only(['id', 'tipo', 'local_id', 'local', 'nota']),
            'titulo' => $explicacion->titulo,
            'que_paso' => $explicacion->quePaso,
            'creado_en' => EnUtc::de($revision->getRawOriginal('creado_en')),
            'resuelto_en' => EnUtc::de($revision->getRawOriginal('resuelto_en')),
            'resuelto_por' => $revision->getAttribute('resolvio'),
        ];
    }
}
