<?php

namespace Pos\Api\Eventos;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Pos\Api\Motivo;
use Pos\Application\Eventos\AdministrarCotizaciones;
use Pos\Application\Eventos\AvanzarCotizacion;
use Pos\Infrastructure\Eventos\Cotizacion;

final readonly class ContenidoController
{
    private const array CONCEPTOS = ['mozos', 'alquiler', 'traslado', 'otro'];

    private const array FORMAS = ['efectivo', 'tarjeta', 'yape', 'plin', 'transferencia'];

    public function __construct(
        private AdministrarCotizaciones $cotizaciones,
        private AvanzarCotizacion $avance,
        private PresentarCotizacion $presentar,
    ) {}

    public function agregarLinea(Request $peticion, int $cotizacion): JsonResponse
    {
        return $this->completa($this->cotizaciones->agregarLinea($cotizacion, $peticion->validate([
            'producto_id' => ['nullable', 'integer:strict'],
            'descripcion' => ['nullable', 'string', 'max:300'],
            'cantidad_mil' => ['required', 'integer:strict', 'min:1', 'max:10000000'],
            'precio_unit_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000'],
            'costo_unit_mc' => ['nullable', 'integer:strict', 'min:0', 'max:100000000000'],
        ])), 201);
    }

    public function editarLinea(Request $peticion, int $cotizacion, int $linea): JsonResponse
    {
        return $this->completa($this->cotizaciones->editarLinea($cotizacion, $linea, $peticion->validate([
            'descripcion' => ['sometimes', 'required', 'string', 'max:300'],
            'cantidad_mil' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:10000000'],
            'precio_unit_cent' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:100000000'],
            'costo_unit_mc' => ['sometimes', 'nullable', 'integer:strict', 'min:0', 'max:100000000000'],
        ])));
    }

    public function retirarLinea(int $cotizacion, int $linea): JsonResponse
    {
        return $this->completa($this->cotizaciones->retirarLinea($cotizacion, $linea));
    }

    public function agregarCargo(Request $peticion, int $cotizacion): JsonResponse
    {
        return $this->completa($this->cotizaciones->agregarCargo($cotizacion, $peticion->validate([
            'concepto' => ['required', Rule::in(self::CONCEPTOS)],
            'descripcion' => ['nullable', 'string', 'max:300'],
            'monto_cent' => ['required', 'integer:strict', 'min:0', 'max:1000000000'],
            'costo_cent' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:1000000000'],
        ])), 201);
    }

    public function editarCargo(Request $peticion, int $cotizacion, int $cargo): JsonResponse
    {
        return $this->completa($this->cotizaciones->editarCargo($cotizacion, $cargo, $peticion->validate([
            'concepto' => ['sometimes', 'required', Rule::in(self::CONCEPTOS)],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:300'],
            'monto_cent' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:1000000000'],
            'costo_cent' => ['sometimes', 'required', 'integer:strict', 'min:0', 'max:1000000000'],
        ])));
    }

    public function retirarCargo(int $cotizacion, int $cargo): JsonResponse
    {
        return $this->completa($this->cotizaciones->retirarCargo($cotizacion, $cargo));
    }

    public function registrarAdelanto(Request $peticion, int $cotizacion): JsonResponse
    {
        $peticion->validate([
            'monto_cent' => ['required', 'integer:strict', 'min:1', 'max:100000000000'],
            'forma' => ['required', Rule::in(self::FORMAS)],
            'comprobante' => ['nullable', 'string', 'regex:/^[A-Z0-9]{4}-[0-9]{1,8}$/'],
        ]);

        return $this->completa($this->avance->registrarAdelanto(
            $cotizacion,
            $peticion->integer('monto_cent'),
            $peticion->string('forma')->value(),
            $peticion->filled('comprobante') ? $peticion->string('comprobante')->value() : null,
        ), 201);
    }

    public function anularAdelanto(Request $peticion, int $cotizacion, int $adelanto): JsonResponse
    {
        return $this->completa($this->avance->anularAdelanto($cotizacion, $adelanto, Motivo::de($peticion)));
    }

    private function completa(Cotizacion $cotizacion, int $estado = 200): JsonResponse
    {
        return new JsonResponse($this->presentar->completa($cotizacion), $estado);
    }
}
