<?php

namespace Pos\Api\Eventos;

use Carbon\CarbonImmutable;
use Core\Api\CodigoDeError;
use Core\Api\Orden;
use Core\Api\Pagina;
use Core\Api\Problema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Pos\Api\Busqueda;
use Pos\Api\Rangos;
use Pos\Application\Eventos\AdministrarCotizaciones;
use Pos\Application\Eventos\AvanzarCotizacion;
use Pos\Domain\Eventos\EstadoDeCotizacion;
use Pos\Infrastructure\Configuracion\Ambiente;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Configuracion\Personalizacion;
use Pos\Infrastructure\Eventos\Cotizacion;
use Pos\Infrastructure\Eventos\PlatosDelEvento;
use Pos\Infrastructure\Permisos\Local;

final readonly class CotizacionesController
{
    public function __construct(
        private AdministrarCotizaciones $cotizaciones,
        private AvanzarCotizacion $avance,
        private PresentarCotizacion $presentar,
    ) {}

    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'estado' => ['nullable', Rule::enum(EstadoDeCotizacion::class)],
            'tipo_evento' => ['nullable', 'string', 'max:80'],
            'ambiente_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'importe_desde' => ['nullable', 'regex:/^[0-9]{1,15}$/'],
            'importe_hasta' => ['nullable', 'regex:/^[0-9]{1,15}$/'],
        ]);
        $consulta = Cotizacion::query()->withExists(['lineas as sin_costo' => fn ($lineas) => $lineas->where('sin_costo', true)])
            ->when($peticion->filled('local_id'), fn ($filas) => $filas->where('local_id', $peticion->integer('local_id')));
        if ($peticion->filled('estado')) {
            Cotizacion::enEstado($consulta, EstadoDeCotizacion::from($peticion->string('estado')->value()));
        }
        if ($peticion->filled('tipo_evento')) {
            $consulta->whereRaw('lower(trim(tipo_evento)) = lower(trim(?))', [$peticion->string('tipo_evento')->value()]);
        }
        Rangos::iguales($peticion, $consulta, ['ambiente_id']);
        Rangos::deFecha($peticion, $consulta, 'desde', 'hasta', "(fecha_evento at time zone 'America/Lima')::date");
        Rangos::deImporte($peticion, $consulta, 'total_cent');
        Busqueda::aplicar($peticion, $consulta, ['cliente_nombre', 'tipo_evento', 'codigo']);

        $veCostos = [];

        return Pagina::de($peticion, $consulta, new Orden('cotizaciones', ['id' => 'desc']), function (Cotizacion $una) use (&$veCostos): array {
            $veCostos[$una->local_id] ??= $this->presentar->veCostos($una->local_id);

            return $this->presentar->enLista($una, $veCostos[$una->local_id]);
        });
    }

    public function ver(int $cotizacion): JsonResponse
    {
        return $this->completa(Cotizacion::query()->findOrFail($cotizacion));
    }

    public function crear(Request $peticion): JsonResponse
    {
        return $this->completa($this->cotizaciones->crear($this->datos($peticion->validate([
            'local_id' => ['required', 'integer:strict'],
            'cliente_id' => ['nullable', 'integer:strict'],
            'cliente_nombre' => ['required', 'string', 'max:200'],
            'tipo_evento' => ['required', 'string', 'max:80'],
            'personas' => ['required', 'integer:strict', 'min:1', 'max:100000'],
            'fecha_evento' => ['required', 'string', 'date_format:Y-m-d\TH:i:sP'],
            'duracion_horas' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:72'],
            'ambiente_id' => ['nullable', 'integer:strict'],
            'vigente_hasta' => ['required', 'date_format:Y-m-d'],
            'horas_personal_proyectadas' => ['nullable', 'integer:strict', 'min:0', 'max:100000'],
        ]))), 201);
    }

    public function editar(Request $peticion, int $cotizacion): JsonResponse
    {
        return $this->completa($this->cotizaciones->editar($cotizacion, $this->datos($peticion->validate([
            'cliente_id' => ['sometimes', 'nullable', 'integer:strict'],
            'cliente_nombre' => ['sometimes', 'required', 'string', 'max:200'],
            'tipo_evento' => ['sometimes', 'required', 'string', 'max:80'],
            'personas' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:100000'],
            'fecha_evento' => ['sometimes', 'required', 'string', 'date_format:Y-m-d\TH:i:sP'],
            'duracion_horas' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:72'],
            'ambiente_id' => ['sometimes', 'nullable', 'integer:strict'],
            'vigente_hasta' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'horas_personal_proyectadas' => ['sometimes', 'nullable', 'integer:strict', 'min:0', 'max:100000'],
        ]))));
    }

    public function cambiarEstado(Request $peticion, int $cotizacion): JsonResponse
    {
        $peticion->validate([
            'estado' => ['required', Rule::in(['borrador', 'enviada', 'confirmada', 'cerrada', 'cancelada'])],
            'motivo' => ['nullable', 'string', 'max:200'],
            'costo_real_cent' => ['nullable', 'integer:strict', 'min:0', 'max:100000000000'],
            'horas_personal_reales' => ['nullable', 'integer:strict', 'min:0', 'max:100000'],
        ]);

        return $this->completa($this->avance->cambiarEstado(
            $cotizacion,
            EstadoDeCotizacion::from($peticion->string('estado')->value()),
            $peticion->filled('motivo') ? $peticion->string('motivo')->value() : null,
            $peticion->filled('costo_real_cent') ? $peticion->integer('costo_real_cent') : null,
            $peticion->filled('horas_personal_reales') ? $peticion->integer('horas_personal_reales') : null,
        ));
    }

    public function platos(int $cotizacion, PlatosDelEvento $platos): JsonResponse
    {
        $localId = Cotizacion::query()->findOrFail($cotizacion)->local_id;
        $veCostos = $this->presentar->veCostos($localId);

        return new JsonResponse(['datos' => array_map(
            fn (array $plato): array => [...$plato, 'costo_unit_mc' => $veCostos ? $plato['costo_unit_mc'] : null],
            $platos->listar($localId),
        )]);
    }

    public function documento(int $cotizacion): JsonResponse
    {
        $guardada = Cotizacion::query()->findOrFail($cotizacion);
        $empresa = Empresa::actual();
        $local = Local::query()->findOrFail($guardada->local_id);

        return new JsonResponse([
            'codigo' => $guardada->codigo,
            'estado' => $guardada->estadoActual()->value,
            'empresa' => ['nombre' => $empresa->nombre_comercial ?? $empresa->razon_social, 'razon_social' => $empresa->razon_social, 'ruc' => $empresa->ruc],
            'local' => ['nombre' => $local->nombre, 'direccion' => $local->getAttribute('direccion')],
            'cliente_nombre' => $guardada->cliente_nombre,
            'tipo_evento' => $guardada->tipo_evento,
            'personas' => $guardada->personas,
            'fecha_evento' => $guardada->fecha_evento->toIso8601String(),
            'duracion_horas' => $guardada->duracion_horas,
            'ambiente' => $guardada->ambiente_id === null ? null : Ambiente::query()->whereKey($guardada->ambiente_id)->value('nombre'),
            'vigente_hasta' => $guardada->vigente_hasta,
            'lineas' => $guardada->lineas()->get()->map(PresentarCotizacion::linea(...))->all(),
            'cargos' => $guardada->cargos()->get()->map(PresentarCotizacion::cargo(...))->all(),
            'total_cent' => $guardada->total_cent,
            'adelantado_cent' => $guardada->adelantadoCent(),
            'saldo_cent' => AdministrarCotizaciones::saldoCent($guardada),
            'pie' => Personalizacion::de('documentos')['pie_documento'] ?? null,
        ]);
    }

    private function completa(Cotizacion $cotizacion, int $estado = 200): JsonResponse
    {
        return new JsonResponse($this->presentar->completa($cotizacion), $estado);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function datos(array $datos): array
    {
        if (isset($datos['cliente_id']) && ! $this->presentar->administraClientes()) {
            throw Problema::de(CodigoDeError::SinCapacidad);
        }

        return isset($datos['fecha_evento']) && is_string($datos['fecha_evento'])
            ? [...$datos, 'fecha_evento' => CarbonImmutable::parse($datos['fecha_evento'])->utc()]
            : $datos;
    }
}
