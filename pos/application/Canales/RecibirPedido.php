<?php

namespace Pos\Application\Canales;

use Core\Api\CodigoDeError;
use Core\Api\Problema;
use Core\Audit\Bitacora;
use Illuminate\Support\Facades\DB;
use Pos\Domain\Caja\EstadoDelTurno;
use Pos\Domain\Calculo\AfectacionIgv;
use Pos\Domain\Calculo\CalculadoraDeComprobante;
use Pos\Domain\Calculo\ComprobantePorCalcular;
use Pos\Domain\Calculo\LineaPorCalcular;
use Pos\Domain\Canales\CanalPropio;
use Pos\Domain\Canales\EstadoDePedido;
use Pos\Domain\Canales\SeleccionDeOpciones;
use Pos\Infrastructure\Caja\TurnoDeCaja;
use Pos\Infrastructure\Canales\CartaPublicada;
use Pos\Infrastructure\Canales\EnlacePublico;
use Pos\Infrastructure\Canales\PedidoEnLinea;
use Pos\Infrastructure\Canales\ZonaDeReparto;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Configuracion\TasasDeLaEmpresa;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Permisos\Local;

final readonly class RecibirPedido
{
    private const int UNIDAD_MIL = 1000;

    public function __construct(private CartaPublicada $carta) {}

    public static function estaAbierto(int $localId): bool
    {
        return Empresa::actual()->estado_suscripcion !== 'solo_lectura'
            && TasasDeLaEmpresa::en(Calendario::hoy())['igv_tasa_bp'] !== null
            && TurnoDeCaja::query()->where('local_id', $localId)->where('estado', EstadoDelTurno::Abierto)->exists();
    }

    /** @param  array<string, mixed>  $datos */
    public function recibir(EnlacePublico $enlace, CanalPropio $canal, array $datos): PedidoEnLinea
    {
        return DB::transaction(function () use ($enlace, $canal, $datos): PedidoEnLinea {
            $local = Local::query()->lock('for no key update')->findOrFail($enlace->local_id);
            if ($local->getAttribute($canal->ajuste()) !== true) {
                throw ErrorDeCanales::CanalApagado->problema();
            }
            if (! self::estaAbierto($local->id)) {
                throw ErrorDeCanales::NoRecibePedidos->problema();
            }
            self::revisarMesa($enlace);

            $tasas = TasasDeLaEmpresa::en(Calendario::hoy());
            $lineas = $this->lineas($local->id, $canal, $datos['lineas'], (int) $tasas['igv_tasa_bp']);
            $paraLlevar = ! $canal->seConsumeAqui() || ($canal === CanalPropio::Kiosco && ($datos['para_llevar'] ?? false));
            $bolsas = $paraLlevar ? (int) ($datos['bolsas'] ?? 0) : 0;
            if ($bolsas > 0 && $tasas['icbper_monto_cent'] === null) {
                throw Problema::de(CodigoDeError::DatosInvalidos, ['bolsas' => 'Las bolsas no están disponibles. Quítalas para continuar.']);
            }
            $calculado = CalculadoraDeComprobante::calcular(new ComprobantePorCalcular(
                array_map(fn (array $linea): LineaPorCalcular => new LineaPorCalcular(
                    $linea['precio_unit_cent'], $linea['cantidad_mil'], 0, $linea['afectacion_igv'], $linea['tasa_bp'],
                ), $lineas),
                $bolsas, $tasas['icbper_monto_cent'] ?? 0, null,
            ));
            $consumo = $calculado->importeTotalCent - $calculado->totalIcbperCent;
            $entrega = $canal === CanalPropio::Delivery ? self::entrega($local, $datos, $consumo) : ['envio_cent' => 0];
            $total = $calculado->importeTotalCent + $entrega['envio_cent'];
            if ($total !== $datos['total_cent']) {
                throw ErrorDeCanales::PrecioCambio->problema(['total_cent' => $total]);
            }

            $dia = Calendario::diaOperativo($local->id);
            $pedido = PedidoEnLinea::query()->create([
                'local_id' => $local->id, 'dia_operativo' => $dia,
                'numero' => (int) PedidoEnLinea::query()->where('local_id', $local->id)->where('dia_operativo', $dia)->max('numero') + 1,
                'canal' => $canal, 'mesa_id' => $enlace->mesa_id, 'estado' => $canal->estadoInicial((bool) $local->getAttribute('confirma_mozo')),
                'seguimiento' => DireccionPublica::seguimiento(), 'nombre' => $datos['nombre'] ?? null, 'telefono' => $datos['telefono'] ?? null,
                'nota' => $datos['nota'] ?? null, 'para_llevar' => $paraLlevar, 'forma_de_pago' => $canal->formaDePago(), 'bolsas' => $bolsas,
                'consumo_cent' => $consumo, 'igv_cent' => $calculado->totalIgvCent, 'icbper_cent' => $calculado->totalIcbperCent, 'total_cent' => $total, ...$entrega,
            ]);
            foreach ($lineas as $posicion => $linea) {
                $importe = $calculado->lineas[$posicion];
                $pedido->lineas()->create([...$linea, 'igv_cent' => $importe->igvCent, 'total_cent' => $importe->totalCent]);
            }
            Bitacora::registrar(AccionDeCanales::RecibirPedido, 'pedido_en_linea', $pedido->id, ['canal' => $canal->value, 'total_cent' => $total], $local->id);

            return $pedido->refresh();
        });
    }

    private static function revisarMesa(EnlacePublico $enlace): void
    {
        if ($enlace->mesa_id !== null && PedidoEnLinea::query()->where('mesa_id', $enlace->mesa_id)->where('estado', EstadoDePedido::PorConfirmar)
            ->count() >= config()->integer('canales.pedidos_por_confirmar_por_mesa')) {
            throw ErrorDeCanales::DemasiadosPorConfirmar->problema();
        }
    }

    /**
     * @param  list<array<string, mixed>>  $pedidas
     * @return list<array{producto_id: int, nombre: string, cantidad_mil: int, precio_unit_cent: int, afectacion_igv: string, tasa_bp: int, opciones: list<array{modificador_id: int, nombre: string, precio_cent: int}>, nota: string|null}>
     */
    private function lineas(int $localId, CanalPropio $canal, array $pedidas, int $igvBp): array
    {
        $platos = $this->carta->platos($localId, $canal->preciosQueUsa());
        $lineas = [];
        foreach ($pedidas as $posicion => $pedida) {
            $plato = $platos[$pedida['producto_id']] ?? null;
            if ($plato === null || $plato['precio_cent'] === null) {
                throw ErrorDeCanales::PlatoNoDisponible->problema(['producto_id' => $pedida['producto_id']]);
            }
            $opciones = self::opciones($plato, array_values($pedida['opciones'] ?? []), $posicion);
            $lineas[] = [
                'producto_id' => $plato['id'], 'nombre' => $plato['nombre'], 'cantidad_mil' => $pedida['cantidad'] * self::UNIDAD_MIL,
                'precio_unit_cent' => $plato['precio_cent'] + array_sum(array_column($opciones, 'precio_cent')),
                'afectacion_igv' => $plato['afectacion_igv'],
                'tasa_bp' => $plato['afectacion_igv'] === AfectacionIgv::Gravada->value ? $igvBp : 0,
                'opciones' => $opciones, 'nota' => $pedida['nota'] ?? null,
            ];
        }

        return $lineas;
    }

    /**
     * @param  array{id: int, categoria_id: int, variante_de_id: int|null, nombre: string, descripcion: string|null, foto_url: string|null, precio_cent: int|null, afectacion_igv: string, aplica_icbper: bool, grupos: list<array{id: int, nombre: string, minimo: int, maximo: int, opciones: list<array{id: int, nombre: string, precio_cent: int}>}>}  $plato
     * @param  list<int>  $elegidas
     * @return list<array{modificador_id: int, nombre: string, precio_cent: int}>
     */
    private static function opciones(array $plato, array $elegidas, int $posicion): array
    {
        $grupos = array_map(fn (array $grupo): array => [
            'minimo' => $grupo['minimo'], 'maximo' => $grupo['maximo'], 'opciones' => array_column($grupo['opciones'], 'id'),
        ], $plato['grupos']);
        if (! SeleccionDeOpciones::esValida($grupos, $elegidas)) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ["lineas.$posicion.opciones" => "Revisa las opciones de {$plato['nombre']}."]);
        }
        $todas = array_merge([], ...array_column($plato['grupos'], 'opciones'));

        return array_values(array_map(
            fn (array $opcion): array => ['modificador_id' => $opcion['id'], 'nombre' => $opcion['nombre'], 'precio_cent' => $opcion['precio_cent']],
            array_filter($todas, fn (array $opcion): bool => in_array($opcion['id'], $elegidas, true)),
        ));
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{zona_id: int, zona_nombre: string, direccion: string, referencia: string|null, envio_cent: int}
     */
    private static function entrega(Local $local, array $datos, int $consumoCent): array
    {
        $zona = ZonaDeReparto::query()->where('local_id', $local->id)->where('activa', true)->whereKey($datos['zona_id'] ?? 0)->first()
            ?? throw Problema::de(CodigoDeError::DatosInvalidos, ['zona_id' => 'Elige una zona de reparto.']);
        if ($consumoCent < (int) $local->getAttribute('delivery_minimo_cent')) {
            throw ErrorDeCanales::BajoElMinimo->problema(['minimo_cent' => (int) $local->getAttribute('delivery_minimo_cent')]);
        }

        return [
            'zona_id' => $zona->id, 'zona_nombre' => $zona->nombre, 'direccion' => (string) $datos['direccion'],
            'referencia' => $datos['referencia'] ?? null, 'envio_cent' => $zona->costo_cent,
        ];
    }
}
