<?php

namespace Pos\Application\Clientes;

use Core\Api\CodigoDeError;
use Core\Api\OperacionEnLinea;
use Core\Api\Problema;
use Illuminate\Support\Facades\DB;
use Pos\Application\Carta\Maestros;
use Pos\Domain\Clientes\Documento;
use Pos\Infrastructure\Clientes\Cliente;
use Pos\Infrastructure\Clientes\Consentimiento;
use Pos\Infrastructure\Clientes\Direccion;
use Pos\Infrastructure\Clientes\RastroDelCliente;
use Pos\Infrastructure\Eventos\Cotizacion;

final class AdministrarClientes
{
    private const string RESPUESTAS_CON_SUS_DATOS = '$.** ? (@.cliente_id == $id || (@.id == $id && exists(@.consentimientos)) || (exists(@.tipo_evento) && @.id == $cotizaciones[*]))';

    /** @param  array<string, mixed>  $datos */
    public static function crear(array $datos): Cliente
    {
        return DB::transaction(function () use ($datos): Cliente {
            $cliente = new Cliente($datos);
            self::comprobarDocumento($cliente);
            $cliente->save();
            Maestros::anotar(AccionDeClientes::Crear, $cliente);

            return $cliente->refresh();
        });
    }

    /** @param  array<string, mixed>  $datos */
    public static function editar(int $id, array $datos): Cliente
    {
        return DB::transaction(function () use ($id, $datos): Cliente {
            $cliente = self::bloquear($id)->fill($datos);
            $campos = array_keys($cliente->getDirty());
            if ($campos !== []) {
                self::comprobarDocumento($cliente);
                $cliente->save();
                Maestros::anotar(AccionDeClientes::Editar, $cliente, ['campos' => $campos]);
            }

            return $cliente;
        });
    }

    public static function agregarDireccion(int $id, string $direccion, ?string $referencia): Cliente
    {
        return DB::transaction(function () use ($id, $direccion, $referencia): Cliente {
            $cliente = self::bloquear($id);
            $nueva = Direccion::query()->create(['cliente_id' => $id, 'direccion' => $direccion, 'referencia' => $referencia]);
            Maestros::anotar(AccionDeClientes::AgregarDireccion, $cliente, ['direccion_id' => $nueva->id]);

            return $cliente;
        });
    }

    public static function retirarDireccion(int $id, int $direccionId): Cliente
    {
        return DB::transaction(function () use ($id, $direccionId): Cliente {
            $cliente = self::bloquear($id);
            $direccion = Direccion::query()->where('cliente_id', $id)->findOrFail($direccionId);
            if ($direccion->retirada_en === null) {
                Direccion::query()->whereKey($direccionId)->update(['retirada_en' => DB::raw('now()')]);
                Maestros::anotar(AccionDeClientes::RetirarDireccion, $cliente, ['direccion_id' => $direccionId]);
            }

            return $cliente;
        });
    }

    public static function consentir(int $id, string $finalidad, bool $otorgado, string $canal, ?string $texto): Cliente
    {
        return DB::transaction(function () use ($id, $finalidad, $otorgado, $canal, $texto): Cliente {
            $cliente = self::bloquear($id);
            if ($otorgado && $texto === null) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['texto_aceptado' => 'Escribe el texto que aceptó.']);
            }
            if (! $otorgado) {
                $anterior = Consentimiento::query()->where('cliente_id', $id)->where('finalidad', $finalidad)->orderByDesc('id')->first();
                $texto = $anterior?->otorgado === true ? $anterior->texto_aceptado : throw ErrorDeClientes::SinConsentimiento->problema();
            }
            Consentimiento::query()->create(['cliente_id' => $id, 'finalidad' => $finalidad, 'otorgado' => $otorgado, 'canal' => $canal, 'texto_aceptado' => $texto]);
            Maestros::anotar(AccionDeClientes::RegistrarConsentimiento, $cliente, ['finalidad' => $finalidad, 'otorgado' => $otorgado]);

            return $cliente;
        });
    }

    public static function anonimizar(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $cliente = Cliente::query()->lockForUpdate()->findOrFail($id);
            if ($cliente->anonimizado_en !== null) {
                return;
            }
            if (Cotizacion::query()->where('cliente_id', $id)->where('estado', 'confirmada')->exists()) {
                throw ErrorDeClientes::EventoConfirmado->problema();
            }
            $cotizaciones = Cotizacion::query()->where('cliente_id', $id)->pluck('id')->all();
            RastroDelCliente::borrar($id);
            OperacionEnLinea::vaciarLasQueCumplen(self::RESPUESTAS_CON_SUS_DATOS, ['id' => $id, 'cotizaciones' => $cotizaciones]);
            Maestros::anotar(AccionDeClientes::Anonimizar, $cliente, ['motivo' => 'pedido_del_titular']);
        });
    }

    private static function bloquear(int $id): Cliente
    {
        $cliente = Cliente::query()->lockForUpdate()->findOrFail($id);

        return $cliente->anonimizado_en === null ? $cliente : throw ErrorDeClientes::Anonimizado->problema();
    }

    private static function comprobarDocumento(Cliente $cliente): void
    {
        if ($cliente->tipo_doc === null && $cliente->num_doc === null) {
            return;
        }
        $documento = Documento::tryFrom($cliente->tipo_doc ?? '');
        $motivo = match (true) {
            $documento === null => ['tipo_doc' => 'Elige el tipo de documento.'],
            ! $documento->acepta($cliente->num_doc ?? '') => ['num_doc' => $documento->formato()],
            default => null,
        };
        if ($motivo !== null) {
            throw Problema::de(CodigoDeError::DatosInvalidos, $motivo);
        }
    }
}
