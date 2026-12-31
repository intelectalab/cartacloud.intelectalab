<?php

namespace Pos\Application\Sincronizacion;

use Core\Api\Problema;
use Pos\Application\Clientes\AdministrarClientes;
use Pos\Domain\Clientes\Documento;
use Pos\Infrastructure\Clientes\Cliente;

final readonly class GuardarCliente implements Manejador
{
    public function guardar(OperacionDelEquipo $operacion): array
    {
        $datos = $operacion->validate([
            'tipo_doc' => ['nullable', 'required_with:num_doc', 'string', 'max:2'],
            'num_doc' => ['nullable', 'required_with:tipo_doc', 'string', 'max:15'],
            'nombre' => ['required', 'string', 'max:200'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'correo' => ['nullable', 'email', 'max:200'],
        ]);
        $documento = isset($datos['num_doc']) ? Documento::tryFrom($datos['tipo_doc']) : null;
        if (isset($datos['num_doc']) && $documento?->acepta($datos['num_doc']) !== true) {
            throw OperacionRechazada::porDatos(['num_doc' => $documento?->formato() ?? 'Elige el tipo de documento.']);
        }
        $yaEsta = $documento === null ? null : Cliente::query()->where('tipo_doc', $documento->value)->where('num_doc', $datos['num_doc'])
            ->whereNull('anonimizado_en')->orderBy('id')->first();
        if ($yaEsta !== null) {
            return ['cliente_id' => $yaEsta->id, 'ya_existia' => true];
        }
        try {
            return ['cliente_id' => AdministrarClientes::crear($datos)->id, 'ya_existia' => false];
        } catch (Problema) {
            throw OperacionRechazada::porDatos(['num_doc' => 'Revisa el documento del cliente.']);
        }
    }
}
