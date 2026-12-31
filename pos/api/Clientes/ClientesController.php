<?php

namespace Pos\Api\Clientes;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Pos\Api\Busqueda;
use Pos\Application\Carta\Maestros;
use Pos\Application\Clientes\AccionDeClientes;
use Pos\Application\Clientes\AdministrarClientes;
use Pos\Domain\Clientes\Documento;
use Pos\Infrastructure\Clientes\Cliente;
use Pos\Infrastructure\Clientes\Consentimiento;
use Pos\Infrastructure\Clientes\Direccion;
use Pos\Infrastructure\Clientes\RastroDelCliente;

final class ClientesController
{
    private const array CANALES = ['presencial', 'telefono', 'correo', 'whatsapp', 'web'];

    public function listar(Request $peticion): JsonResponse
    {
        $consulta = Cliente::query()->whereNull('anonimizado_en');
        Busqueda::aplicar($peticion, $consulta, ['nombre', 'num_doc', 'telefono', 'correo']);

        return Pagina::de($peticion, $consulta, new Orden('clientes', ['id' => 'desc']), self::presentar(...));
    }

    public function ver(int $cliente): JsonResponse
    {
        return self::ficha(Cliente::query()->findOrFail($cliente));
    }

    public function crear(Request $peticion): JsonResponse
    {
        return self::ficha(AdministrarClientes::crear($peticion->validate([
            'nombre' => ['required', 'string', 'max:200'],
            'tipo_doc' => ['nullable', Rule::enum(Documento::class)],
            'num_doc' => ['nullable', 'string', 'max:15'],
            'telefono' => ['nullable', 'string', 'regex:/^\+?[0-9 ]{6,18}$/'],
            'correo' => ['nullable', 'string', 'email', 'max:200'],
        ])), 201);
    }

    public function editar(Request $peticion, int $cliente): JsonResponse
    {
        return self::ficha(AdministrarClientes::editar($cliente, $peticion->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:200'],
            'tipo_doc' => ['sometimes', 'nullable', Rule::enum(Documento::class)],
            'num_doc' => ['sometimes', 'nullable', 'string', 'max:15'],
            'telefono' => ['sometimes', 'nullable', 'string', 'regex:/^\+?[0-9 ]{6,18}$/'],
            'correo' => ['sometimes', 'nullable', 'string', 'email', 'max:200'],
        ])));
    }

    public function agregarDireccion(Request $peticion, int $cliente): JsonResponse
    {
        $peticion->validate([
            'direccion' => ['required', 'string', 'max:300'],
            'referencia' => ['nullable', 'string', 'max:300'],
        ]);

        return self::ficha(AdministrarClientes::agregarDireccion(
            $cliente,
            $peticion->string('direccion')->value(),
            $peticion->filled('referencia') ? $peticion->string('referencia')->value() : null,
        ), 201);
    }

    public function retirarDireccion(int $cliente, int $direccion): JsonResponse
    {
        return self::ficha(AdministrarClientes::retirarDireccion($cliente, $direccion));
    }

    public function consentir(Request $peticion, int $cliente): JsonResponse
    {
        $peticion->validate([
            'finalidad' => ['required', Rule::in(['servicio', 'marketing'])],
            'otorgado' => ['required', 'boolean'],
            'canal' => ['required', Rule::in(self::CANALES)],
            'texto_aceptado' => ['nullable', 'string', 'max:2000'],
        ]);

        return self::ficha(AdministrarClientes::consentir(
            $cliente,
            $peticion->string('finalidad')->value(),
            $peticion->boolean('otorgado'),
            $peticion->string('canal')->value(),
            $peticion->filled('texto_aceptado') ? $peticion->string('texto_aceptado')->value() : null,
        ), 201);
    }

    public function exportar(int $cliente): JsonResponse
    {
        $ficha = Cliente::query()->findOrFail($cliente);
        $datos = [
            'ficha' => [...self::presentar($ficha), 'direcciones' => self::direcciones($cliente)],
            'consentimientos' => Consentimiento::query()->where('cliente_id', $cliente)->orderBy('id')->get()->map(self::presentarConsentimiento(...))->all(),
            'historial' => RastroDelCliente::historial($cliente),
        ];
        Maestros::anotar(AccionDeClientes::Exportar, $ficha);

        return new JsonResponse($datos);
    }

    public function anonimizar(int $cliente): Response
    {
        AdministrarClientes::anonimizar($cliente);

        return response()->noContent();
    }

    private static function ficha(Cliente $cliente, int $estado = 200): JsonResponse
    {
        $vigentes = Consentimiento::query()->selectRaw('distinct on (finalidad) *')->where('cliente_id', $cliente->id)
            ->orderBy('finalidad')->orderByDesc('id')->get();

        return new JsonResponse([
            ...self::presentar($cliente),
            'direcciones' => self::direcciones($cliente->id),
            'consentimientos' => $vigentes->map(self::presentarConsentimiento(...))->all(),
            'consumo' => RastroDelCliente::consumo($cliente->id),
        ], $estado);
    }

    /** @return array<string, mixed> */
    private static function presentar(Cliente $cliente): array
    {
        return [
            'id' => $cliente->id,
            'nombre' => $cliente->nombre,
            'tipo_doc' => $cliente->tipo_doc,
            'num_doc' => $cliente->num_doc,
            'telefono' => $cliente->telefono,
            'correo' => $cliente->correo,
            'creado_en' => $cliente->creado_en->toIso8601String(),
            'anonimizado_en' => $cliente->anonimizado_en?->toIso8601String(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function direcciones(int $clienteId): array
    {
        return array_values(Direccion::query()->where('cliente_id', $clienteId)->whereNull('retirada_en')->orderBy('id')->get()
            ->map(fn (Direccion $una): array => ['id' => $una->id, 'direccion' => $una->direccion, 'referencia' => $una->referencia])->all());
    }

    /** @return array<string, mixed> */
    private static function presentarConsentimiento(Consentimiento $uno): array
    {
        return [
            'finalidad' => $uno->finalidad,
            'otorgado' => $uno->otorgado,
            'canal' => $uno->canal,
            'texto_aceptado' => $uno->texto_aceptado,
            'registrado_en' => $uno->registrado_en->toIso8601String(),
        ];
    }
}
