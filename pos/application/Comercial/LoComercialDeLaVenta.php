<?php

namespace Pos\Application\Comercial;

use Carbon\CarbonImmutable;
use Core\Auth\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Pos\Application\Sincronizacion\OperacionDelEquipo;
use Pos\Application\Sincronizacion\OperacionRechazada;
use Pos\Domain\Calculo\CalculoInvalido;
use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Comercial\CanjeDePuntos;
use Pos\Domain\Comercial\ComponenteElegido;
use Pos\Domain\Comercial\LineaPromocionable;
use Pos\Domain\Comercial\MotorDePromociones;
use Pos\Domain\Comercial\PrecioDeCombo;
use Pos\Domain\Comercial\Puntos;
use Pos\Domain\Comercial\TratamientoDelCanje;
use Pos\Infrastructure\Carta\Producto;
use Pos\Infrastructure\Clientes\Cliente;
use Pos\Infrastructure\Comercial\ComponenteDeCombo;
use Pos\Infrastructure\Comercial\Cupon;
use Pos\Infrastructure\Comercial\MovimientoDePuntos;
use Pos\Infrastructure\Comercial\Promocion;
use Pos\Infrastructure\Comercial\UsosDePromociones;

final readonly class LoComercialDeLaVenta
{
    public function leer(OperacionDelEquipo $operacion, ?int $clienteId): VentaComercial
    {
        $datos = $operacion->validate([
            'canal' => ['required', 'string'],
            'totales.consumo_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'lineas' => ['required', 'list', 'min:1', 'max:300'],
            'lineas.*.id' => ['required', 'uuid'],
            'lineas.*.producto_id' => ['nullable', 'integer:strict', 'min:1'],
            'lineas.*.cantidad_mil' => ['required', 'integer:strict', 'min:1', 'max:1000000000'],
            'lineas.*.precio_unit_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'lineas.*.descuento_cent' => ['nullable', 'integer:strict', 'min:0', 'max:100000000000'],
            'lineas.*.total_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'lineas.*.valor_venta_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'lineas.*.agregado_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'lineas.*.anulado_en' => ['nullable', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'lineas.*.modificadores' => ['nullable', 'list', 'max:50'],
            'lineas.*.modificadores.*.id' => ['required', 'uuid'],
            'lineas.*.modificadores.*.modificador_id' => ['nullable', 'integer:strict', 'min:1'],
            'lineas.*.modificadores.*.precio_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'lineas.*.modificadores.*.linea_componente_id' => ['nullable', 'uuid'],
            'lineas.*.componentes' => ['nullable', 'list', 'max:20'],
            'lineas.*.componentes.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'lineas.*.componentes.*.componente_id' => ['nullable', 'integer:strict', 'min:1'],
            'lineas.*.componentes.*.producto_id' => ['required', 'integer:strict', 'min:1'],
            'lineas.*.componentes.*.nombre' => ['required', 'string', 'max:200'],
            'lineas.*.componentes.*.cantidad_mil' => ['required', 'integer:strict', 'min:1', 'max:1000000'],
            'lineas.*.componentes.*.recargo_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'lineas.*.componentes.*.area_preparacion_id' => ['nullable', 'integer:strict', 'min:1'],
            'promociones' => ['nullable', 'list', 'max:50'],
            'promociones.*.promocion_id' => ['required', 'integer:strict', 'min:1', 'distinct'],
            'promociones.*.cupon_id' => ['nullable', 'integer:strict', 'min:1'],
            'promociones.*.nombre' => ['required', 'string', 'max:120'],
            'promociones.*.descuento_cent' => ['required', 'integer:strict', 'min:1', 'max:100000000000'],
            'promociones.*.lineas' => ['required', 'list', 'min:1', 'max:300'],
            'promociones.*.lineas.*.linea_id' => ['required', 'uuid'],
            'promociones.*.lineas.*.descuento_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'canje' => ['nullable', 'array'],
            'canje.puntos' => ['required_with:canje', 'integer:strict', 'min:1', 'max:1000000000'],
            'canje.monto_cent' => ['required_with:canje', 'integer:strict', 'min:1', 'max:100000000000'],
            'canje.tratamiento' => ['required_with:canje', Rule::enum(TratamientoDelCanje::class)],
            'canje.lineas' => ['nullable', 'list', 'max:300'],
            'canje.lineas.*.linea_id' => ['required', 'uuid'],
            'canje.lineas.*.descuento_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'sugerencias' => ['nullable', 'list', 'max:200'],
            'sugerencias.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'sugerencias.*.producto_id' => ['required', 'integer:strict', 'min:1'],
            'sugerencias.*.sugerir_producto_id' => ['required', 'integer:strict', 'min:1'],
            'sugerencias.*.fuente' => ['required', Rule::in(['regla', 'historial'])],
            'sugerencias.*.mostrada_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'sugerencias.*.aceptada' => ['required', 'boolean'],
        ]);
        $venta = new VentaComercial(
            $datos['canal'], $clienteId, array_column($datos['lineas'], null, 'id'),
            array_values($datos['promociones'] ?? []), $datos['canje'] ?? null, array_values($datos['sugerencias'] ?? []), $datos['totales']['consumo_cent'],
        );
        self::exigirRelaciones($venta);

        return $venta;
    }

    /** @return list<string> */
    public function diferencias(VentaComercial $venta): array
    {
        try {
            return [...self::enLasPromociones($venta), ...self::enLosCupones($venta), ...self::enElCanje($venta)];
        } catch (CalculoInvalido) {
            return ['promocion'];
        }
    }

    public function registrar(VentaComercial $venta, string $ventaId, string $dia, int $localId, ConsumosDeLaVenta $consumos): void
    {
        self::guardarComponentes($venta, $consumos);
        DB::table('venta_promocion')->insert(array_map(fn (array $promocion): array => [
            'tenant_id' => Tenancy::actual(), 'venta_id' => $ventaId, 'dia_operativo' => $dia, 'promocion_id' => $promocion['promocion_id'],
            'cupon_id' => $promocion['cupon_id'] ?? null, 'nombre' => $promocion['nombre'], 'descuento_cent' => $promocion['descuento_cent'],
            'lineas' => json_encode($promocion['lineas'], JSON_THROW_ON_ERROR),
        ], $venta->promociones));
        UsosDePromociones::contarEnCupones($ventaId);
        self::moverPuntos($venta, $ventaId);
        self::guardarSugerencias($venta, $ventaId, $dia, $localId);
    }

    public function anular(string $ventaId): void
    {
        UsosDePromociones::contarEnCupones($ventaId);
        $porCliente = MovimientoDePuntos::query()->where('venta_id', $ventaId)->groupBy('cliente_id')->selectRaw('cliente_id, sum(puntos)::int as saldo')->pluck('saldo', 'cliente_id');
        foreach ($porCliente as $clienteId => $puntos) {
            if ((int) $puntos !== 0) {
                MovimientoDePuntos::query()->create(['cliente_id' => $clienteId, 'venta_id' => $ventaId, 'puntos' => -(int) $puntos, 'motivo' => 'ajuste', 'nota' => 'Venta anulada']);
            }
        }
    }

    private static function exigirRelaciones(VentaComercial $venta): void
    {
        $componentes = array_merge(...array_values(array_map(fn (array $linea): array => $linea['componentes'] ?? [], $venta->lineas)));
        $productos = [
            ...array_column($componentes, 'producto_id'),
            ...array_column($venta->sugerencias, 'producto_id'), ...array_column($venta->sugerencias, 'sugerir_producto_id'),
        ];
        $delCombo = array_filter(array_column($componentes, 'componente_id'));
        $promociones = array_column($venta->promociones, 'promocion_id');
        $motivo = match (true) {
            Producto::query()->whereIn('id', $productos)->count() !== count(array_unique($productos)) => ['lineas' => 'Uno de los platos no existe en tu empresa.'],
            ComponenteDeCombo::query()->whereIn('id', $delCombo)->count() !== count(array_unique($delCombo)) => ['lineas' => 'Uno de los platos del combo no existe en tu empresa.'],
            Promocion::query()->whereIn('id', $promociones)->count() !== count($promociones) => ['promociones' => 'La promoción no existe en tu empresa.'],
            default => null,
        };
        foreach ($venta->promociones as $posicion => $promocion) {
            $cuponId = $promocion['cupon_id'] ?? null;
            if ($cuponId !== null && Cupon::query()->whereKey($cuponId)->where('promocion_id', $promocion['promocion_id'])->doesntExist()) {
                $motivo ??= ["promociones.$posicion.cupon_id" => 'El cupón no es de esa promoción.'];
            }
        }
        foreach ($venta->lineas as $linea) {
            $suyos = array_column($linea['componentes'] ?? [], 'id');
            if (array_diff(array_filter(array_column($linea['modificadores'] ?? [], 'linea_componente_id')), $suyos) !== []) {
                $motivo ??= ['lineas' => 'Una opción no corresponde a su plato del combo.'];
            }
        }
        if ($motivo !== null) {
            throw OperacionRechazada::porDatos($motivo);
        }
    }

    /** @return list<string> */
    private static function enLasPromociones(VentaComercial $venta): array
    {
        if ($venta->promociones === []) {
            return [];
        }
        $lineas = $venta->vigentes();
        $categorias = Producto::query()->whereIn('id', array_filter(array_column($lineas, 'producto_id')))->pluck('categoria_id', 'id');
        $calculado = MotorDePromociones::aplicar($venta->canal, array_values(array_map(fn (array $linea): LineaPromocionable => new LineaPromocionable(
            $linea['producto_id'] ?? 0, (int) ($categorias[$linea['producto_id'] ?? 0] ?? 0), $linea['precio_unit_cent'], self::extrasDe($linea), $linea['cantidad_mil'],
            ($linea['descuento_cent'] ?? 0) - $venta->descuentoAutomatico($linea['id']), AdministrarPromociones::enElLocal(CarbonImmutable::parse($linea['agregado_en'])),
        ), $lineas)), array_values(Promocion::query()->findMany(array_column($venta->promociones, 'promocion_id'))->map(AdministrarPromociones::porAplicar(...))->all()));

        $declarado = array_column($venta->promociones, 'descuento_cent', 'promocion_id');
        $esperado = $calculado->porPromocion;
        ksort($declarado);
        ksort($esperado);
        $porLinea = array_map($venta->descuentoPorPromocion(...), array_keys($lineas));

        return $declarado === $esperado && $porLinea === $calculado->descuentoPorLinea ? [] : ['promocion'];
    }

    /** @return list<string> */
    private static function enLosCupones(VentaComercial $venta): array
    {
        $diferencias = [];
        foreach ($venta->promociones as $declarada) {
            $promocion = Promocion::query()->lockForUpdate()->whereKey($declarada['promocion_id'])->firstOrFail();
            $cupon = isset($declarada['cupon_id']) ? Cupon::query()->lockForUpdate()->whereKey($declarada['cupon_id'])->firstOrFail() : null;
            $usos = UsosDePromociones::porPromocion([$promocion->id])[$promocion->id] ?? 0;
            $sinCupon = $promocion->requiere_cupon && $cupon === null;
            $sinUsos = ($promocion->usos_maximos !== null && $usos >= $promocion->usos_maximos)
                || ($cupon?->usos_maximos !== null && $cupon->usos >= $cupon->usos_maximos)
                || ($promocion->usos_por_cliente !== null
                    && ($venta->clienteId === null || UsosDePromociones::delCliente($promocion->id, $venta->clienteId) >= $promocion->usos_por_cliente));
            $diferencias = [...$diferencias, ...($sinCupon ? ['cupon'] : []), ...($sinUsos ? ['usos_de_promocion'] : [])];
        }

        return array_values(array_unique($diferencias));
    }

    /** @return list<string> */
    private static function enElCanje(VentaComercial $venta): array
    {
        if ($venta->canje === null) {
            return [];
        }
        $programa = AdministrarPuntos::vigente();
        $tratamiento = TratamientoDelCanje::tryFrom($programa->canje ?? '');
        if ($programa === null || $tratamiento === null || $tratamiento->value !== $venta->canje['tratamiento'] || $venta->clienteId === null) {
            return ['canje'];
        }
        $lineas = $venta->vigentes();
        $calculado = CanjeDePuntos::calcular($venta->canje['puntos'], $programa->valor_punto_cent, array_values(array_map(
            fn (array $linea): int => EnteroExacto::sumar($linea['total_cent'], $venta->descuentoPorCanje($linea['id'])), $lineas,
        )), $tratamiento);
        $coincide = [$calculado->puntosUsados, $calculado->montoCent, $calculado->descuentoPorLinea]
            === [$venta->canje['puntos'], $venta->canje['monto_cent'], array_map($venta->descuentoPorCanje(...), array_keys($lineas))];
        Cliente::query()->lockForUpdate()->find($venta->clienteId);

        return [...($coincide ? [] : ['canje']), ...(AdministrarPuntos::saldo($venta->clienteId) < $venta->canje['puntos'] ? ['saldo_de_puntos'] : [])];
    }

    /** @param  array<string, mixed>  $linea */
    private static function extrasDe(array $linea): int
    {
        $opciones = fn (?string $componenteId): array => array_column(array_filter(
            $linea['modificadores'] ?? [], fn (array $modificador): bool => ($modificador['linea_componente_id'] ?? null) === $componenteId,
        ), 'precio_cent');
        $componentes = array_values($linea['componentes'] ?? []);

        return $componentes === [] ? EnteroExacto::sumar(...$opciones(null)) : PrecioDeCombo::calcular(0, $opciones(null), array_map(
            fn (array $componente): ComponenteElegido => new ComponenteElegido($componente['cantidad_mil'], $componente['recargo_cent'], $opciones($componente['id'])), $componentes,
        ))->extrasCent;
    }

    private static function guardarComponentes(VentaComercial $venta, ConsumosDeLaVenta $consumos): void
    {
        foreach ($venta->lineas as $lineaId => $linea) {
            DB::table('venta_detalle_componente')->insert(array_map(fn (array $componente): array => [
                'id' => $componente['id'], 'tenant_id' => Tenancy::actual(), 'venta_detalle_id' => $lineaId, 'componente_id' => $componente['componente_id'] ?? null,
                'producto_id' => $componente['producto_id'], 'nombre' => $componente['nombre'], 'cantidad_mil' => $componente['cantidad_mil'], 'recargo_cent' => $componente['recargo_cent'],
                'area_preparacion_id' => $componente['area_preparacion_id'] ?? null, 'receta_version_id' => $consumos->versionDe($lineaId, $componente['id']),
                'costo_unit_mc' => $consumos->costoDelComponenteMc($lineaId, $componente['id']),
            ], $linea['componentes'] ?? []));
            foreach ($linea['modificadores'] ?? [] as $modificador) {
                if (isset($modificador['linea_componente_id'])) {
                    DB::table('venta_detalle_modificador')->where('tenant_id', Tenancy::actual())->where('id', $modificador['id'])
                        ->update(['linea_componente_id' => $modificador['linea_componente_id']]);
                }
            }
        }
    }

    private static function moverPuntos(VentaComercial $venta, string $ventaId): void
    {
        $programa = AdministrarPuntos::vigente();
        $cliente = $venta->clienteId === null ? null : Cliente::query()->whereKey($venta->clienteId)->whereNull('anonimizado_en')->first();
        if ($cliente === null) {
            return;
        }
        if ($venta->canje !== null) {
            MovimientoDePuntos::query()->create([
                'cliente_id' => $cliente->id, 'venta_id' => $ventaId, 'puntos' => -$venta->canje['puntos'], 'motivo' => 'canje',
                'monto_cent' => $venta->canje['monto_cent'], 'lineas' => $venta->canje['lineas'] ?? [],
            ]);
        }
        $ganados = $programa === null ? 0 : Puntos::porConsumo($venta->consumoCent, $programa->cent_por_punto);
        if ($ganados > 0) {
            MovimientoDePuntos::query()->create(['cliente_id' => $cliente->id, 'venta_id' => $ventaId, 'puntos' => $ganados, 'motivo' => 'acumulacion', 'monto_cent' => $venta->consumoCent]);
        }
    }

    private static function guardarSugerencias(VentaComercial $venta, string $ventaId, string $dia, int $localId): void
    {
        $contados = [];
        $filas = [];
        foreach ($venta->sugerencias as $sugerencia) {
            $sugerido = $sugerencia['sugerir_producto_id'];
            $suma = (bool) $sugerencia['aceptada'] && ! isset($contados[$sugerido]);
            $contados[$sugerido] = $suma || isset($contados[$sugerido]) ? true : null;
            $filas[] = [
                'id' => $sugerencia['id'], 'tenant_id' => Tenancy::actual(), 'local_id' => $localId, 'venta_id' => $ventaId, 'dia_operativo' => $dia,
                'producto_id' => $sugerencia['producto_id'], 'sugerir_producto_id' => $sugerido, 'fuente' => $sugerencia['fuente'],
                'mostrada_en' => $sugerencia['mostrada_en'], 'aceptada' => (bool) $sugerencia['aceptada'],
                'importe_cent' => $suma ? EnteroExacto::sumar(...array_map(
                    fn (array $linea): int => ($linea['producto_id'] ?? null) === $sugerido ? $linea['valor_venta_cent'] : 0, array_values($venta->vigentes()),
                )) : 0,
            ];
        }
        DB::table('sugerencia_mostrada')->insert($filas);
    }
}
