<?php

namespace Pos\Application\Sincronizacion;

use Core\Audit\Bitacora;
use Illuminate\Validation\Rule;
use Pos\Application\Comprobantes\EscribirComprobante;
use Pos\Domain\Comprobantes\MotivoDeNota;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Sincronizacion\MotivoDeRechazo;
use Pos\Infrastructure\Comprobantes\Baja;
use Pos\Infrastructure\Comprobantes\Comprobante;
use Pos\Infrastructure\Dispositivos\SeriesDeCaja;

final readonly class GuardarNotaDeCredito implements Manejador
{
    public function __construct(private SeriesDeCaja $series, private NumeracionDelEquipo $numeracion, private TurnosDelEquipo $turnos) {}

    public function guardar(OperacionDelEquipo $operacion): array
    {
        $datos = $operacion->validate([
            'nota_id' => ['required', 'uuid'],
            'comprobante_id' => ['required', 'uuid'],
            'serie' => ['required', 'string', 'regex:/\A[A-Z0-9]{4}\z/'],
            'correlativo' => ['required', 'integer:strict', 'min:1', 'max:99999999'],
            'emitido_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'motivo_codigo' => ['required', 'string', Rule::in([MotivoDeNota::Anulacion->value, MotivoDeNota::DevolucionTotal->value])],
            'motivo' => ['required', 'string', 'max:100'],
            'importe_total_cent' => ['required', 'integer:strict', 'min:1', 'max:100000000000'],
            'autorizacion_id' => ['nullable', 'uuid'],
        ]);
        $equipo = $operacion->dispositivo;
        $original = Comprobante::query()->whereKey($datos['comprobante_id'])->where('local_id', $equipo->local_id)
            ->whereIn('tipo', [Comprobante::FACTURA, Comprobante::BOLETA])->lockForUpdate()->first();
        if ($original === null || ! $original->estado->vale() || Baja::vigenteDe($original->id) !== null) {
            throw new OperacionRechazada(MotivoDeRechazo::ComprobanteNoEncontrado);
        }
        $serie = $this->numeracion->serie($operacion, Comprobante::NOTA_DE_CREDITO, $original->tipo, $datos);
        if ($original->notas()->exists()) {
            throw new OperacionRechazada(MotivoDeRechazo::NotaYaEmitida);
        }
        if ($datos['importe_total_cent'] !== $original->importe_total_cent) {
            throw OperacionRechazada::porDatos(['importe_total_cent' => 'La nota no tiene el mismo importe que el comprobante.']);
        }
        $nota = EscribirComprobante::nota($original, EscribirComprobante::devolucion($original), [
            'id' => $datos['nota_id'], 'serie_id' => $serie->id, 'serie' => $serie->serie, 'correlativo' => $datos['correlativo'], 'emitido_en' => $datos['emitido_en'],
            'motivo_codigo' => $datos['motivo_codigo'], 'motivo_nota' => $datos['motivo'], 'dispositivo_id' => $equipo->id,
        ]);
        $this->numeracion->revisar($equipo->local_id, $serie, $nota->id, $datos['correlativo']);
        $this->series->avanzar($serie, $datos['correlativo']);
        $this->turnos->revisarPermiso($operacion, Capacidad::ComprobanteAnular, 'comprobante', $nota->id, $datos['autorizacion_id'] ?? null);
        Bitacora::registrar(AccionDeSincronizacion::EmitirNota, 'comprobante', $nota->id, [
            'numero' => $nota->numero(), 'sobre' => $original->numero(), 'motivo' => $datos['motivo'], 'autorizacion_id' => $datos['autorizacion_id'] ?? null,
        ], $equipo->local_id);

        return ['comprobante_id' => $nota->id, 'estado' => 'emitido'];
    }
}
