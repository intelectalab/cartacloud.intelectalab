<?php

namespace Pos\Api\Cadena;

use Core\Api\CodigoDeError;
use Core\Api\Orden;
use Core\Api\Pagina;
use Core\Api\Problema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pos\Api\Configuracion\ImagenIncrustada;
use Pos\Api\Costeo\Nombres;
use Pos\Api\EnUtc;
use Pos\Api\Motivo;
use Pos\Application\Cadena\LlenarLista;
use Pos\Domain\Cadena\MomentoDeLista;
use Pos\Domain\Permisos\Capacidad;
use Pos\Infrastructure\Cadena\Ejecucion;
use Pos\Infrastructure\Cadena\ItemDePlantilla;
use Pos\Infrastructure\Cadena\Plantilla;
use Pos\Infrastructure\Cadena\Respuesta;
use Pos\Infrastructure\Permisos\Local;
use Pos\Infrastructure\Permisos\Persona;

final readonly class ListasController
{
    private const array QUIEN_LAS_VE = [Capacidad::TurnoCerrar, Capacidad::ReporteOperativo];

    public function __construct(private LlenarLista $llenar, private Alcance $alcance) {}

    public function listar(Request $peticion): JsonResponse
    {
        $locales = $this->alcance->locales($peticion, ...self::QUIEN_LAS_VE);
        $peticion->validate([
            'estado' => ['nullable', 'in:en_curso,firmada,anulada'],
            'plantilla_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
            'momento' => ['nullable', 'in:apertura,cierre,auditoria'],
        ]);
        $consulta = self::consulta()->whereIn('local_id', $locales)
            ->when($peticion->filled('plantilla_id'), fn (Builder $listas) => $listas->where('plantilla_id', $peticion->integer('plantilla_id')))
            ->when($peticion->filled('momento'), fn (Builder $listas) => $listas->whereIn('plantilla_id', Plantilla::query()->select('id')->where('momento', $peticion->string('momento')->value())));
        Filtros::porDiaDelLocal($peticion, $consulta, 'iniciado_en');
        Filtros::porResponsable($peticion, $consulta, ['usuario_id', 'firmado_por']);
        Filtros::porTexto($peticion, $consulta, [], [
            'plantilla_id' => Plantilla::query(), 'local_id' => Local::query(), 'usuario_id' => Persona::query(), 'firmado_por' => Persona::query(),
        ]);
        match ($peticion->string('estado')->value()) {
            'en_curso' => $consulta->whereNull('firmado_en')->whereNull('anulada_en'),
            'firmada' => $consulta->whereNotNull('firmado_en'),
            'anulada' => $consulta->whereNotNull('anulada_en'),
            default => $consulta,
        };

        return Pagina::de($peticion, $consulta, new Orden('listas-llenadas', ['iniciado_en' => 'desc'], 'id'), self::presentar(...));
    }

    public function ver(string $ejecucion): JsonResponse
    {
        $lista = $this->visible($ejecucion);
        $momento = MomentoDeLista::from((string) $lista->getAttribute('momento'));
        $respuestas = Nombres::agregar(
            Respuesta::query()->select(['item_id', 'cumple', 'comentario', 'respondido_por', 'respondido_en'])->selectRaw('foto_url is not null as con_foto'),
            'respondido_por', Persona::query(),
        )->where('ejecucion_id', $ejecucion)->get()->keyBy('item_id');
        $items = ItemDePlantilla::query()->whereKey($lista->items)->get()->keyBy('id');
        $revision = LlenarLista::revisar($lista, $momento);

        return new JsonResponse([
            ...self::presentar($lista),
            'anulada_motivo' => $lista->getAttribute('anulada_motivo'),
            'faltan' => $revision->faltan(),
            'items' => array_map(function (int $id) use ($items, $respuestas): array {
                $respuesta = $respuestas->get($id);

                return [
                    ...($items->get($id)?->only(['id', 'texto', 'obligatorio', 'exige_foto', 'peso']) ?? ['id' => $id]),
                    'respuesta' => $respuesta === null ? null : [
                        ...$respuesta->only(['cumple', 'comentario', 'con_foto']),
                        'respondio' => $respuesta->getAttribute('nombre_de_respondido_por'),
                        'respondido_en' => EnUtc::de($respuesta->getAttribute('respondido_en')),
                    ],
                ];
            }, $lista->items),
        ]);
    }

    public function foto(string $ejecucion, int $item): JsonResponse
    {
        $this->visible($ejecucion);

        return new JsonResponse(['foto' => Respuesta::query()->where('ejecucion_id', $ejecucion)->where('item_id', $item)->whereNotNull('foto_url')->firstOrFail()->foto_url]);
    }

    public function empezar(Request $peticion): JsonResponse
    {
        $peticion->validate(['plantilla_id' => ['required', 'integer:strict', 'min:1']]);

        return new JsonResponse(['id' => $this->llenar->empezar($peticion->integer('local_id'), $peticion->integer('plantilla_id'))->id], 201);
    }

    public function responder(Request $peticion, string $ejecucion): Response
    {
        $peticion->validate([
            'item_id' => ['required', 'integer:strict', 'min:1'],
            'cumple' => ['required', 'boolean:strict'],
            'comentario' => ['sometimes', 'nullable', 'string', 'max:500'],
            'foto' => ['sometimes', 'nullable', new ImagenIncrustada],
        ]);
        $datos = ['cumple' => $peticion->boolean('cumple')];
        foreach (['comentario', 'foto'] as $campo) {
            if ($peticion->has($campo)) {
                $datos[$campo] = $peticion->filled($campo) ? $peticion->string($campo)->value() : null;
            }
        }
        $this->llenar->responder($ejecucion, $peticion->integer('item_id'), $datos);

        return response()->noContent();
    }

    public function firmar(string $ejecucion): Response
    {
        $this->llenar->firmar($ejecucion);

        return response()->noContent();
    }

    public function anular(Request $peticion, string $ejecucion): Response
    {
        $this->llenar->anular($ejecucion, Motivo::de($peticion));

        return response()->noContent();
    }

    private function visible(string $id): Ejecucion
    {
        $lista = self::consulta()->findOrFail($id);
        foreach (self::QUIEN_LAS_VE as $capacidad) {
            if ($this->alcance->tiene($capacidad, $lista->local_id)) {
                return $lista;
            }
        }
        throw Problema::de(CodigoDeError::SinCapacidad);
    }

    /** @return Builder<Ejecucion> */
    private static function consulta(): Builder
    {
        $consulta = Nombres::agregar(Ejecucion::query(), 'plantilla_id', Plantilla::query());
        $consulta->selectSub(Plantilla::query()->select('momento')->whereColumn('checklist_plantilla.id', 'checklist_ejecucion.plantilla_id'), 'momento');
        $consulta = Nombres::agregar($consulta, 'local_id', Local::query());
        $consulta = Nombres::agregar($consulta, 'usuario_id', Persona::query());

        return Nombres::agregar($consulta, 'firmado_por', Persona::query());
    }

    /** @return array<string, mixed> */
    private static function presentar(Ejecucion $lista): array
    {
        return [
            ...$lista->only(['id', 'local_id', 'plantilla_id', 'puntaje_bp']),
            'lista' => $lista->getAttribute('nombre_de_plantilla_id'),
            'momento' => $lista->getAttribute('momento'),
            'local' => $lista->getAttribute('nombre_de_local_id'),
            'empezo' => $lista->getAttribute('nombre_de_usuario_id'),
            'firmo' => $lista->getAttribute('nombre_de_firmado_por'),
            'estado' => match (true) {
                $lista->anulada_en !== null => 'anulada',
                $lista->firmado_en !== null => 'firmada',
                default => 'en_curso',
            },
            'iniciado_en' => EnUtc::de($lista->iniciado_en),
            'firmado_en' => EnUtc::de($lista->firmado_en),
        ];
    }
}
