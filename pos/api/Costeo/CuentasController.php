<?php

namespace Pos\Api\Costeo;

use Core\Api\Orden;
use Core\Api\Pagina;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Pos\Api\EnUtc;
use Pos\Api\Motivo;
use Pos\Api\Rangos;
use Pos\Application\Costeo\PagarAProveedores;
use Pos\Application\Costeo\PagoNuevo;
use Pos\Domain\Costeo\FormaDePagoAProveedor;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Costeo\CuentaPorPagar;
use Pos\Infrastructure\Costeo\CuentasGuardadas;
use Pos\Infrastructure\Costeo\PagoAProveedor;

final readonly class CuentasController
{
    public function __construct(private CuentasGuardadas $cuentas, private PagarAProveedores $pagos) {}

    public function listar(Request $peticion): JsonResponse
    {
        $peticion->validate([
            'estado' => ['nullable', 'in:por_pagar,vencida,pagada'],
            'proveedor_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'vence_desde' => ['nullable', 'date_format:Y-m-d'],
            'vence_hasta' => ['nullable', 'date_format:Y-m-d'],
            'importe_desde' => ['nullable', 'regex:/^[0-9]{1,15}$/'],
            'importe_hasta' => ['nullable', 'regex:/^[0-9]{1,15}$/'],
        ]);
        $localId = $peticion->integer('local_id');
        $hoy = Calendario::diaOperativo($localId);
        $consulta = $this->cuentas->listado($localId)
            ->when($peticion->filled('estado'), fn (Builder $cuentas) => CuentasGuardadas::enEstado($cuentas, $peticion->string('estado')->value(), $hoy));
        Rangos::iguales($peticion, $consulta, ['proveedor_id']);
        Rangos::deFecha($peticion, $consulta, 'vence_desde', 'vence_hasta', 'vence_en');
        Rangos::deImporte($peticion, $consulta, 'monto_cent');
        Calendario::enPeriodo($consulta, 'creado_en', $localId, $peticion->input('desde'), $peticion->input('hasta'));

        return Pagina::de($peticion, $consulta, new Orden("cuentas-por-pagar-$localId", ['vence_en' => 'asc'], 'id'), fn (CuentaPorPagar $cuenta): array => self::presentar($cuenta, $hoy));
    }

    public function saldos(Request $peticion): JsonResponse
    {
        $proveedores = $this->cuentas->saldos($peticion->integer('local_id'));

        return new JsonResponse([
            'saldo_cent' => array_sum(array_column($proveedores, 'saldo_cent')),
            'vencido_cent' => array_sum(array_column($proveedores, 'vencido_cent')),
            'proveedores' => $proveedores,
        ]);
    }

    public function cajas(Request $peticion): JsonResponse
    {
        return new JsonResponse(['datos' => $this->cuentas->cajasAbiertas($peticion->integer('local_id'))]);
    }

    public function ver(int $cuenta): JsonResponse
    {
        $guardada = $this->cuentas->listado(null)->findOrFail($cuenta);

        return new JsonResponse([
            ...self::presentar($guardada, Calendario::diaOperativo($guardada->local_id)),
            'local_id' => $guardada->local_id,
            'pagos' => $this->cuentas->pagos($cuenta)->get()->map(fn (PagoAProveedor $pago): array => [
                ...$pago->only(['id', 'monto_cent', 'forma', 'referencia', 'caja', 'anulado_motivo']),
                'pagado_en' => EnUtc::de($pago->getRawOriginal('pagado_en')),
                'registrado_por' => $pago->getAttribute('registro'),
                'anulado_en' => EnUtc::de($pago->getRawOriginal('anulado_en')),
                'anulado_por' => $pago->getAttribute('anulo'),
            ])->all(),
        ]);
    }

    public function pagar(Request $peticion, int $cuenta): JsonResponse
    {
        $peticion->validate([
            'monto_cent' => ['required', 'integer:strict', 'min:1', 'max:100000000000'],
            'forma' => ['required', Rule::enum(FormaDePagoAProveedor::class)],
            'turno_id' => ['nullable', 'uuid'],
            'referencia' => ['nullable', 'string', 'max:80'],
        ]);
        $this->pagos->pagar($cuenta, $peticion->integer('monto_cent'), self::pago($peticion));

        return $this->ver($cuenta)->setStatusCode(201);
    }

    public function anular(Request $peticion, int $pago): JsonResponse
    {
        $this->pagos->anular($pago, Motivo::de($peticion));

        return $this->ver(PagoAProveedor::query()->findOrFail($pago)->cuenta_por_pagar_id);
    }

    public static function pago(Request $datos): PagoNuevo
    {
        $referencia = trim($datos->string('referencia')->value());

        return new PagoNuevo(
            FormaDePagoAProveedor::from($datos->string('forma')->value()),
            $datos->filled('turno_id') ? $datos->string('turno_id')->value() : null,
            $referencia === '' ? null : $referencia,
        );
    }

    /** @return array<string, mixed> */
    private static function presentar(CuentaPorPagar $cuenta, string $hoy): array
    {
        return [
            ...$cuenta->only(['id', 'proveedor_id', 'proveedor', 'recepcion_id', 'doc_proveedor', 'monto_cent', 'saldo_cent', 'vence_en']),
            'estado' => match (true) {
                $cuenta->saldo_cent === 0 => 'pagada',
                $cuenta->vence_en !== null && $cuenta->vence_en < $hoy => 'vencida',
                default => 'por_pagar',
            },
            'creado_en' => EnUtc::de($cuenta->getRawOriginal('creado_en')),
        ];
    }
}
