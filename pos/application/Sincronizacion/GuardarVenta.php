<?php

namespace Pos\Application\Sincronizacion;

use Core\Auth\Tenancy\Tenancy;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Pos\Application\Comercial\ConsultarConsumos;
use Pos\Application\Comercial\ConsumosDeLaVenta;
use Pos\Application\Comercial\LoComercialDeLaVenta;
use Pos\Application\Comercial\VentaComercial;
use Pos\Domain\Caja\DiaOperativo;
use Pos\Domain\Caja\FormaDePago;
use Pos\Domain\Caja\Pago;
use Pos\Domain\Calculo\AfectacionIgv;
use Pos\Domain\Calculo\BaseDeRecargo;
use Pos\Domain\Calculo\EnteroExacto;
use Pos\Domain\Calculo\LineaPorCalcular;
use Pos\Domain\Calculo\Recargo;
use Pos\Domain\Costeo\ConceptoDeVenta;
use Pos\Domain\Costeo\Costo;
use Pos\Domain\Costeo\ImporteDeVenta;
use Pos\Domain\Costeo\TipoDeMovimientoDeStock;
use Pos\Domain\Costeo\VentaNeta;
use Pos\Domain\Permisos\Capacidad;
use Pos\Domain\Reportes\CanalDeVenta;
use Pos\Domain\Sincronizacion\LineaDeclarada;
use Pos\Domain\Sincronizacion\MotivoDeRechazo;
use Pos\Domain\Sincronizacion\TipoDeOperacion;
use Pos\Domain\Sincronizacion\TotalesDeclarados;
use Pos\Domain\Sincronizacion\VentaDeclarada;
use Pos\Domain\Sincronizacion\VerificacionDeVenta;
use Pos\Infrastructure\Caja\TurnoDeCaja;
use Pos\Infrastructure\Clientes\Cliente;
use Pos\Infrastructure\Configuracion\Ambiente;
use Pos\Infrastructure\Configuracion\Mesa;
use Pos\Infrastructure\Configuracion\TasasDeLaEmpresa;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Costeo\Origen;
use Pos\Infrastructure\Permisos\AsignacionesGuardadas;
use Pos\Infrastructure\Sincronizacion\BandejaDeRevision;
use Pos\Infrastructure\Sincronizacion\DescargaDeInsumos;
use Pos\Infrastructure\Sincronizacion\LineaRecibida;
use Pos\Infrastructure\Sincronizacion\OperacionRecibida;
use Pos\Infrastructure\Sincronizacion\TipoDeRevision;
use Pos\Infrastructure\Sincronizacion\VentaRecibida;

final readonly class GuardarVenta implements Manejador
{
    private const int IMPORTE_COMPLETO_BP = 10_000;

    public function __construct(
        private TurnosDelEquipo $turnos,
        private DescargaDeInsumos $insumos,
        private AsignacionesGuardadas $asignaciones,
        private LoComercialDeLaVenta $comercial,
        private ConsultarConsumos $consumos,
        private PagosConTarjeta $tarjetas,
    ) {}

    public function guardar(OperacionDelEquipo $operacion): array
    {
        $datos = self::conCliente(self::leer($operacion));
        $equipo = $operacion->dispositivo;
        $ventaId = $datos['venta_id'];
        $dia = $datos['dia_operativo'];
        $turno = $this->turnos->bloquear($operacion, $datos['turno_id']);
        if (VentaRecibida::query()->whereKey($ventaId)->exists()) {
            throw new OperacionRechazada(MotivoDeRechazo::YaRegistrado);
        }
        $this->exigirRelaciones($equipo->local_id, $datos);

        $vigentes = array_values(array_filter($datos['lineas'], fn (array $linea): bool => ! isset($linea['anulado_en'])));
        $loComercial = $this->comercial->leer($operacion, $datos['cliente_id'] ?? null);
        $consumos = $this->consumos->de($equipo->local_id, $loComercial->lineas, $datos['cobrada_en']);
        $diferencias = array_values(array_unique([...self::verificar($datos, $vigentes), ...$this->comercial->diferencias($loComercial)]));
        $verificacion = $diferencias === [] ? 'coincide' : 'difiere';
        $totales = $datos['totales'];

        VentaRecibida::query()->create([
            'id' => $ventaId, 'dia_operativo' => $dia, 'local_id' => $equipo->local_id, 'caja_id' => $equipo->caja_id, 'turno_id' => $turno->id,
            'dispositivo_id' => $equipo->id, 'canal' => $datos['canal'], 'mesa_id' => $datos['mesa_id'] ?? null,
            'mesas_unidas' => empty($datos['mesas_unidas']) ? null : '{'.implode(',', $datos['mesas_unidas']).'}',
            'numero_pedido' => $datos['numero_pedido'] ?? null, 'comensales' => $datos['comensales'] ?? null, 'mozo_id' => $datos['mozo_id'] ?? null,
            'cajero_id' => $datos['cajero_id'] ?? $operacion->personaId(), 'cliente_id' => $datos['cliente_id'] ?? null,
            'abierta_en' => $datos['abierta_en'], 'cobrada_en' => $datos['cobrada_en'], ...$totales,
            'venta_neta_cent' => VentaNeta::calcular(array_map(
                fn (array $linea): ImporteDeVenta => new ImporteDeVenta(ConceptoDeVenta::Consumo, $linea['total_cent'], $linea['igv_cent']), $vigentes,
            )),
            'costo_cent' => Costo::enCentimos(EnteroExacto::sumar(...array_map(
                fn (array $linea): int => Costo::deCantidad($linea['cantidad_mil'], $consumos->costoUnitMc($linea['id'])), $vigentes,
            ))),
            'estado' => 'cobrada', 'verificacion' => $verificacion, 'hora_dispositivo' => $operacion->hora()?->format('Y-m-d H:i:s.uP'),
        ]);
        $this->guardarLineas($ventaId, $dia, $datos['lineas'], $consumos);
        $this->comercial->registrar($loComercial, $ventaId, $dia, $equipo->local_id, $consumos);
        $this->guardarPagos($ventaId, $dia, $datos['pagos']);
        $this->tarjetas->consumir($equipo->local_id, $ventaId, $datos['pagos']);
        $this->insumos->descontar(
            $equipo->local_id, $consumos->insumos(array_column($vigentes, 'cantidad_mil', 'id')),
            TipoDeMovimientoDeStock::Venta, new Origen('venta', $ventaId), $dia,
        );

        $this->revisar($operacion, $turno, $datos, $vigentes, $diferencias, $loComercial);

        return ['venta_id' => $ventaId, 'verificacion' => $verificacion, 'diferencias' => $diferencias];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  list<array<string, mixed>>  $vigentes
     * @param  list<string>  $diferencias
     */
    private function revisar(OperacionDelEquipo $operacion, TurnoDeCaja $turno, array $datos, array $vigentes, array $diferencias, VentaComercial $loComercial): void
    {
        $localId = $operacion->dispositivo->local_id;
        $ventaId = $datos['venta_id'];
        if ($diferencias !== []) {
            BandejaDeRevision::anotar(TipoDeRevision::CalculoDifiere, $localId, 'venta', $ventaId, ['diferencias' => $diferencias]);
        }
        if (TurnosDelEquipo::estaCerrado($turno) || $turno->getAttribute('dia_operativo') !== $datos['dia_operativo']) {
            BandejaDeRevision::anotar(TipoDeRevision::FueraDeTurno, $localId, 'venta', $ventaId, ['turno_id' => $turno->id, 'dia_operativo' => $datos['dia_operativo']]);
        }
        $this->turnos->revisarPermiso($operacion, Capacidad::VentaCobrar, 'venta', $ventaId);
        $this->revisarTopes($operacion, $ventaId, $vigentes, $loComercial);
    }

    /** @param  list<array<string, mixed>>  $lineas */
    private function revisarTopes(OperacionDelEquipo $operacion, string $ventaId, array $lineas, VentaComercial $loComercial): void
    {
        $localId = $operacion->dispositivo->local_id;
        $permisos = $this->asignaciones->permisosDe($operacion->personaId());
        $topes = $permisos->topesEn($localId);
        $conPermiso = fn (Capacidad $capacidad, ?string $autorizacionId): bool => $permisos->tiene($capacidad, $localId)
            || $this->turnos->autoriza($capacidad, $localId, $autorizacionId);
        $cortesias = [];
        $cortesiasCent = 0;
        $excedidas = [];
        foreach ($lineas as $linea) {
            $autorizacionId = $linea['autorizacion_id'] ?? null;
            $descuento = max(0, ($linea['descuento_cent'] ?? 0) - $loComercial->descuentoAutomatico($linea['id']));
            $importe = EnteroExacto::sumar($linea['total_cent'], $linea['descuento_cent'] ?? 0);
            if ($linea['es_cortesia'] ?? false) {
                if (! $conPermiso(Capacidad::CortesiaAplicar, $autorizacionId)) {
                    $cortesias[] = $linea['id'];
                    $cortesiasCent = EnteroExacto::sumar($cortesiasCent, $importe);
                }
            } elseif (EnteroExacto::multiplicar($descuento, self::IMPORTE_COMPLETO_BP) > EnteroExacto::multiplicar($importe, $topes->descuentoBp)
                && ! $conPermiso(Capacidad::DescuentoSobreTope, $autorizacionId)) {
                $excedidas[Capacidad::DescuentoSobreTope->value][] = $linea['id'];
            }
        }
        if ($cortesias !== [] && ($topes->cortesiaCent === 0 || $cortesiasCent > $topes->cortesiaCent)) {
            $excedidas[Capacidad::CortesiaAplicar->value] = $cortesias;
        }
        foreach ($excedidas as $capacidad => $ids) {
            BandejaDeRevision::anotar(TipoDeRevision::SinPermiso, $localId, 'venta', $ventaId, [
                'capacidad' => $capacidad, 'usuario_id' => $operacion->personaId(), 'lineas' => $ids,
            ]);
        }
    }

    /** @param  array<string, mixed>  $datos */
    private function exigirRelaciones(int $localId, array $datos): void
    {
        $mesas = array_unique([...array_filter([$datos['mesa_id'] ?? null]), ...($datos['mesas_unidas'] ?? [])]);
        $propias = Mesa::query()->whereIn('id', $mesas)->whereIn('ambiente_id', Ambiente::query()->select('id')->where('local_id', $localId))->count();
        if ($propias !== count($mesas)) {
            throw OperacionRechazada::porDatos(['mesa_id' => 'La mesa no es de este local.']);
        }
        if (isset($datos['cliente_id']) && Cliente::query()->whereKey($datos['cliente_id'])->doesntExist()) {
            throw OperacionRechazada::porDatos(['cliente_id' => 'El cliente no existe en tu empresa.']);
        }
        foreach ($datos['lineas'] as $posicion => $linea) {
            if ($linea['total_cent'] !== $linea['valor_venta_cent'] + $linea['igv_cent']) {
                throw OperacionRechazada::porDatos(["lineas.$posicion.total_cent" => 'El total de la línea no es la suma de su valor y su impuesto.']);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  list<array<string, mixed>>  $vigentes
     * @return list<string>
     */
    private static function verificar(array $datos, array $vigentes): array
    {
        $tasas = TasasDeLaEmpresa::en(DiaOperativo::fechaDeEmision(new DateTimeImmutable($datos['cobrada_en']), Calendario::ZONA));
        $totales = $datos['totales'];
        $recargoBp = $datos['recargo_bp'] ?? 0;
        $recibidos = array_values(array_filter(array_column($datos['pagos'], 'recibido_cent'), is_int(...)));
        $vueltos = array_values(array_filter(array_column($datos['pagos'], 'vuelto_cent'), is_int(...)));

        return VerificacionDeVenta::diferencias(new VentaDeclarada(
            array_map(fn (array $linea): LineaDeclarada => new LineaDeclarada(
                new LineaPorCalcular($linea['precio_unit_cent'], $linea['cantidad_mil'], $linea['descuento_cent'] ?? 0, $linea['afectacion_igv'], $linea['tasa_bp']),
                $linea['total_cent'], $linea['valor_venta_cent'], $linea['igv_cent'],
            ), $vigentes),
            array_map(fn (array $pago): Pago => new Pago(FormaDePago::from($pago['forma']), $pago['monto_cent'], (bool) ($pago['es_propina'] ?? false)), array_values($datos['pagos'])),
            new TotalesDeclarados(
                $totales['consumo_cent'], $totales['descuento_cent'], $totales['recargo_cent'], $totales['icbper_cent'], $totales['propina_cent'], $totales['total_cent'],
            ),
            $datos['bolsas'] ?? 0,
            $recargoBp === 0 ? null : new Recargo(BaseDeRecargo::from($datos['recargo_base']), $recargoBp),
            $recibidos === [] ? null : EnteroExacto::sumar(...$recibidos),
            $vueltos === [] ? null : EnteroExacto::sumar(...$vueltos),
        ), $tasas['igv_tasa_bp'], $tasas['icbper_monto_cent']);
    }

    /** @param  list<array<string, mixed>>  $lineas */
    private function guardarLineas(string $ventaId, string $dia, array $lineas, ConsumosDeLaVenta $consumos): void
    {
        $modificadores = [];
        foreach ($lineas as $linea) {
            LineaRecibida::query()->create([
                'id' => $linea['id'], 'venta_id' => $ventaId, 'dia_operativo' => $dia, 'producto_id' => $linea['producto_id'] ?? null, 'nombre' => $linea['nombre'],
                'cantidad_mil' => $linea['cantidad_mil'], 'precio_unit_cent' => $linea['precio_unit_cent'], 'descuento_cent' => $linea['descuento_cent'] ?? 0,
                'total_cent' => $linea['total_cent'], 'afectacion_igv' => $linea['afectacion_igv'], 'tasa_bp' => $linea['tasa_bp'],
                'valor_venta_cent' => $linea['valor_venta_cent'], 'igv_cent' => $linea['igv_cent'],
                'costo_unit_mc' => $consumos->costoUnitMc($linea['id']), 'receta_version_id' => $consumos->versionDe($linea['id']),
                'area_preparacion_id' => $linea['area_preparacion_id'] ?? null, 'tanda' => $linea['tanda'] ?? null,
                'es_cortesia' => (bool) ($linea['es_cortesia'] ?? false), 'autorizacion_id' => $linea['autorizacion_id'] ?? null,
                'cortesia_causa' => ($linea['es_cortesia'] ?? false) ? $linea['cortesia_causa'] ?? null : null,
                'agregado_por' => $linea['agregado_por'] ?? null, 'agregado_en' => $linea['agregado_en'],
                'enviado_cocina_en' => $linea['enviado_cocina_en'] ?? null, 'anulado_en' => $linea['anulado_en'] ?? null,
            ]);
            foreach ($linea['modificadores'] ?? [] as $modificador) {
                $modificadores[] = [
                    'tenant_id' => Tenancy::actual(), 'id' => $modificador['id'], 'venta_detalle_id' => $linea['id'],
                    'modificador_id' => $modificador['modificador_id'] ?? null, 'nombre' => $modificador['nombre'], 'precio_cent' => $modificador['precio_cent'],
                ];
            }
        }
        DB::table('venta_detalle_modificador')->insert($modificadores);
    }

    /** @param  list<array<string, mixed>>  $pagos */
    private function guardarPagos(string $ventaId, string $dia, array $pagos): void
    {
        DB::table('venta_pago')->insert(array_map(fn (array $pago): array => [
            'tenant_id' => Tenancy::actual(), 'id' => $pago['id'], 'venta_id' => $ventaId, 'dia_operativo' => $dia, 'forma' => $pago['forma'],
            'monto_cent' => $pago['monto_cent'], 'recibido_cent' => $pago['recibido_cent'] ?? null, 'vuelto_cent' => $pago['vuelto_cent'] ?? null,
            'marca_tarjeta' => $pago['marca_tarjeta'] ?? null, 'ultimos4' => $pago['ultimos4'] ?? null, 'referencia' => $pago['referencia'] ?? null,
            'es_propina' => (bool) ($pago['es_propina'] ?? false),
        ], $pagos));
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private static function conCliente(array $datos): array
    {
        if (isset($datos['cliente_id']) || ! isset($datos['cliente_operacion'])) {
            return $datos;
        }
        $registro = OperacionRecibida::query()->where('operacion_uuid', strtolower($datos['cliente_operacion']))
            ->where('tipo', TipoDeOperacion::RegistrarCliente->value)->where('resultado', 'aceptada')->first();

        return [...$datos, 'cliente_id' => $registro?->respuesta['cliente_id'] ?? null];
    }

    /** @return array<string, mixed> */
    private static function leer(OperacionDelEquipo $operacion): array
    {
        return $operacion->validate([
            'venta_id' => ['required', 'uuid'],
            'dia_operativo' => ['required', 'date_format:Y-m-d'],
            'turno_id' => ['required', 'uuid'],
            'canal' => ['required', Rule::enum(CanalDeVenta::class)],
            'mesa_id' => ['nullable', 'integer:strict', 'min:1'],
            'mesas_unidas' => ['nullable', 'list', 'max:50'],
            'mesas_unidas.*' => ['integer:strict', 'min:1'],
            'numero_pedido' => ['nullable', 'integer:strict', 'min:1'],
            'comensales' => ['nullable', 'integer:strict', 'min:1'],
            'mozo_id' => ['nullable', 'integer:strict', 'min:1'],
            'cajero_id' => ['nullable', 'integer:strict', 'min:1'],
            'cliente_id' => ['nullable', 'integer:strict', 'min:1'],
            'cliente_operacion' => ['nullable', 'uuid'],
            'abierta_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'cobrada_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'bolsas' => ['nullable', 'integer:strict', 'min:0', 'max:1000'],
            'recargo_bp' => ['nullable', 'integer:strict', 'min:0', 'max:1300'],
            'recargo_base' => ['nullable', 'exclude_without:recargo_bp', 'required_unless:recargo_bp,0,null', Rule::enum(BaseDeRecargo::class)],
            'lineas' => ['required', 'list', 'min:1', 'max:300'],
            'lineas.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'lineas.*.producto_id' => ['nullable', 'integer:strict', 'min:1'],
            'lineas.*.nombre' => ['required', 'string', 'max:200'],
            'lineas.*.cantidad_mil' => ['required', 'integer:strict', 'min:1', 'max:1000000000'],
            'lineas.*.precio_unit_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'lineas.*.descuento_cent' => ['nullable', 'integer:strict', 'min:0', 'max:100000000000'],
            'lineas.*.total_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'lineas.*.afectacion_igv' => ['required', 'string', Rule::enum(AfectacionIgv::class)],
            'lineas.*.tasa_bp' => ['required', 'integer:strict', 'min:0', 'max:10000'],
            'lineas.*.valor_venta_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'lineas.*.igv_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'lineas.*.modificadores' => ['nullable', 'list', 'max:50'],
            'lineas.*.modificadores.*.id' => ['required', 'uuid'],
            'lineas.*.modificadores.*.modificador_id' => ['nullable', 'integer:strict', 'min:1'],
            'lineas.*.modificadores.*.nombre' => ['required', 'string', 'max:200'],
            'lineas.*.modificadores.*.precio_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'lineas.*.area_preparacion_id' => ['nullable', 'integer:strict', 'min:1'],
            'lineas.*.tanda' => ['nullable', 'integer:strict', 'min:1'],
            'lineas.*.es_cortesia' => ['nullable', 'boolean'],
            'lineas.*.cortesia_causa' => ['nullable', 'string', 'max:200'],
            'lineas.*.autorizacion_id' => ['nullable', 'uuid'],
            'lineas.*.agregado_por' => ['nullable', 'integer:strict', 'min:1'],
            'lineas.*.agregado_en' => ['required', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'lineas.*.enviado_cocina_en' => ['nullable', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'lineas.*.anulado_en' => ['nullable', 'date_format:'.OperacionDelEquipo::INSTANTE],
            'pagos' => ['present', 'list', 'max:50'],
            'pagos.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'pagos.*.forma' => ['required', Rule::enum(FormaDePago::class)],
            'pagos.*.monto_cent' => ['required', 'integer:strict', 'min:1', 'max:100000000000'],
            'pagos.*.recibido_cent' => ['nullable', 'integer:strict', 'min:0', 'max:100000000000'],
            'pagos.*.vuelto_cent' => ['nullable', 'integer:strict', 'min:0', 'max:100000000000'],
            'pagos.*.es_propina' => ['nullable', 'boolean'],
            'pagos.*.marca_tarjeta' => ['nullable', 'string', 'max:40'],
            'pagos.*.ultimos4' => ['nullable', 'string', 'regex:/\A[0-9]{4}\z/'],
            'pagos.*.referencia' => ['nullable', 'string', 'max:80'],
            'pagos.*.tarjeta_codigo' => ['nullable', 'string', 'max:40'],
            'pagos.*.tarjeta_sin_red' => ['nullable', 'boolean'],
            'totales' => ['required', 'array'],
            'totales.consumo_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'totales.descuento_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'totales.recargo_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'totales.icbper_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'totales.propina_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
            'totales.total_cent' => ['required', 'integer:strict', 'min:0', 'max:100000000000'],
        ]);
    }
}
