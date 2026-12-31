<?php

namespace Pos\Api\Caja;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Application\Caja\CerrarTurno;
use Pos\Domain\Caja\DiferenciaPorForma;

final readonly class CierreDeTurnoController
{
    public function __construct(private CerrarTurno $cerrar) {}

    public function __invoke(Request $peticion, string $turno): JsonResponse
    {
        $peticion->validate([
            'declarado' => ['required', 'array', 'max:20'],
            'declarado.*.forma_pago' => ['required', 'string', 'max:40', 'distinct'],
            'declarado.*.monto_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'cola_pendiente' => ['required', 'integer:strict', 'min:0'],
            'autorizacion_id' => ['nullable', 'uuid'],
        ]);
        /** @var array<string, int> $declarado */
        $declarado = array_column($peticion->array('declarado'), 'monto_cent', 'forma_pago');
        $resultado = $this->cerrar->cerrar(
            $turno,
            $declarado,
            $peticion->integer('cola_pendiente'),
            $peticion->input('autorizacion_id') === null ? null : $peticion->string('autorizacion_id')->value(),
        );
        $arqueo = $resultado->arqueo;

        return new JsonResponse([
            'estado' => $resultado->estado->value,
            'impedimentos' => array_column($resultado->impedimentos, 'value'),
            'declaracion' => $resultado->declaracion,
            'esperado_cent' => $arqueo->esperadoCent,
            'declarado_cent' => $arqueo->declaradoCent,
            'diferencia_cent' => $arqueo->diferenciaCent,
            'por_forma' => array_map(fn (DiferenciaPorForma $linea): array => [
                'forma_pago' => $linea->forma->value,
                'esperado_cent' => $linea->esperadoCent,
                'declarado_cent' => $linea->declaradoCent,
                'diferencia_cent' => $linea->diferenciaCent,
            ], $arqueo->porForma),
        ]);
    }
}
