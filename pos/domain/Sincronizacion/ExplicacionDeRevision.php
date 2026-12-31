<?php

declare(strict_types=1);

namespace Pos\Domain\Sincronizacion;

final readonly class ExplicacionDeRevision
{
    private const string AVISA_A_SOPORTE = 'La venta quedó como se cobró. Compárala con tu comprobante y, si se repite, avisa a soporte.';

    private function __construct(public string $titulo, public string $quePaso, public string $queHacer) {}

    /**
     * @param  array<string, mixed>  $detalle
     * @param  array{persona?: string|null, permiso?: string|null, insumo?: string|null, unidad?: string|null}  $nombres
     */
    public static function de(string $tipo, ?string $objeto, array $detalle, array $nombres = []): self
    {
        return match ($tipo) {
            'rechazo_sync' => self::rechazo($detalle),
            'calculo_difiere' => self::diferencia($objeto, $detalle),
            'reloj_desfasado' => self::reloj($detalle),
            'numeracion_irregular' => self::numeracion($detalle),
            'stock_negativo' => self::stock($detalle, $nombres),
            'sin_permiso' => self::permiso($nombres),
            'fuera_de_turno' => new self(
                'Se registró fuera de su turno',
                'Llegó una operación de un turno que ya estaba cerrado, o de otro día.',
                'Revisa el turno y comprueba que el dinero esté contado una sola vez.',
            ),
            'tarjeta_regalo_sin_red' => new self(
                'Se cobró con tarjeta de regalo sin internet',
                'La caja no pudo comprobar el saldo de la tarjeta al cobrar.',
                'Busca la tarjeta en Clientes y revisa que su saldo alcanzaba.',
            ),
            'comprobante_rechazado' => new self(
                'Un comprobante no llegó bien a SUNAT',
                'SUNAT lo rechazó o no se pudo enviar por un dato.',
                'Abre el comprobante en Caja para ver el motivo y qué hacer.',
            ),
            default => new self(
                'Hay algo por revisar',
                'Llegó una operación que necesita que alguien la mire.',
                'Compárala con lo que pasó en el local.',
            ),
        };
    }

    /** @param  array<string, mixed>  $detalle */
    private static function rechazo(array $detalle): self
    {
        $operacion = is_array($detalle['operacion'] ?? null) ? $detalle['operacion'] : [];
        $titulo = match (TipoDeOperacion::tryFrom(self::texto($operacion['tipo'] ?? null))) {
            TipoDeOperacion::RegistrarVenta => 'No se guardó una venta',
            TipoDeOperacion::EmitirComprobante => 'No se guardó un comprobante',
            TipoDeOperacion::EmitirNotaDeCredito => 'No se guardó una nota de crédito',
            TipoDeOperacion::AnularVenta => 'No se guardó la anulación de una venta',
            TipoDeOperacion::AnularItem => 'No se guardó la anulación de un plato',
            TipoDeOperacion::AbrirTurno => 'No se guardó la apertura de un turno',
            TipoDeOperacion::CerrarTurno => 'No se guardó el cierre de un turno',
            TipoDeOperacion::MoverCaja => 'No se guardó un movimiento de caja',
            TipoDeOperacion::RegistrarAutorizacion => 'No se guardó una autorización',
            default => 'No se guardó una operación de la caja',
        };

        return new self(
            $titulo,
            MotivoDeRechazo::tryFrom(self::texto($detalle['motivo'] ?? null))?->detalle() ?? 'CartaCloud no pudo aceptarla.',
            'La operación sigue guardada en el equipo. Revísala ahí antes de volver a registrarla, para no duplicarla.',
        );
    }

    /** @param  array<string, mixed>  $detalle */
    private static function diferencia(?string $objeto, array $detalle): self
    {
        if ($objeto === 'comprobantes_de_venta') {
            return new self(
                'El comprobante y la venta no suman lo mismo',
                'La venta es de '.self::soles($detalle['esperado_cent'] ?? null).' y sus comprobantes suman '.self::soles($detalle['emitido_cent'] ?? null).'.',
                'Puede faltar un comprobante por llegar: en ese caso se resuelve solo. Si no, revisa la venta.',
            );
        }
        if ($objeto === 'turno_caja') {
            return new self(
                'La caja y CartaCloud esperaban montos distintos',
                'Al cerrar el turno, el equipo mostró un monto esperado distinto del que calcula CartaCloud.',
                'Abre el turno y revisa sus movimientos: puede faltar una venta por subir o un pago hecho desde el panel.',
            );
        }
        $diferencias = array_values(array_unique(array_map(self::nombreDeDiferencia(...), is_array($detalle['diferencias'] ?? null) ? $detalle['diferencias'] : [])));

        return new self(
            $diferencias === ['la hora del comprobante'] ? 'La hora del comprobante no es la de la venta' : 'Un importe no coincide',
            $diferencias === [] ? 'El cálculo de la caja no es igual al de CartaCloud.' : 'No coincide '.self::enumerar($diferencias).'.',
            self::AVISA_A_SOPORTE,
        );
    }

    /** @param  array<string, mixed>  $detalle */
    private static function reloj(array $detalle): self
    {
        $desfaseMs = self::entero($detalle['desfase_ms'] ?? null) ?? 0;
        $minutos = intdiv(abs($desfaseMs), 60_000);
        $tiempo = $minutos >= 120 ? intdiv($minutos, 60).' horas' : "$minutos minutos";

        return new self(
            'El reloj de un equipo no está en hora',
            'El equipo está '.($desfaseMs > 0 ? 'adelantado' : 'atrasado')." $tiempo.",
            'Activa la fecha y hora automáticas en el equipo. Las ventas de ese momento guardan la hora equivocada.',
        );
    }

    /** @param  array<string, mixed>  $detalle */
    private static function numeracion(array $detalle): self
    {
        $serie = self::texto($detalle['serie'] ?? null);
        $esperado = self::entero($detalle['esperado'] ?? null) ?? 0;
        $recibido = self::entero($detalle['recibido'] ?? null) ?? 0;
        $faltan = $recibido - $esperado;

        return new self(
            $faltan > 0 ? 'Se saltaron números de comprobante' : 'Un número de comprobante llegó tarde',
            "Se esperaba $serie-$esperado y llegó $serie-$recibido.".match (true) {
                $faltan === 1 => ' Falta 1 número.',
                $faltan > 1 => " Faltan $faltan números.",
                default => '',
            },
            'Comprueba que la caja haya terminado de subir sus ventas. Si el número no existe, avisa a tu contador.',
        );
    }

    /**
     * @param  array<string, mixed>  $detalle
     * @param  array{persona?: string|null, permiso?: string|null, insumo?: string|null, unidad?: string|null}  $nombres
     */
    private static function stock(array $detalle, array $nombres): self
    {
        $cantidadMil = self::entero($detalle['cantidad_mil'] ?? null);
        $insumo = $nombres['insumo'] ?? 'Un insumo';

        return new self(
            'Un insumo quedó en negativo',
            $cantidadMil === null ? "$insumo se vendió sin tener stock." : trim("$insumo quedó en ".self::cantidad($cantidadMil).' '.($nombres['unidad'] ?? '')).'.',
            'Falta registrar una compra o hacer un conteo.',
        );
    }

    /** @param  array{persona?: string|null, permiso?: string|null, insumo?: string|null, unidad?: string|null}  $nombres */
    private static function permiso(array $nombres): self
    {
        $permiso = $nombres['permiso'] ?? null;

        return new self(
            'Se hizo algo sin permiso',
            ($nombres['persona'] ?? 'Una persona').' no tenía permiso'.($permiso === null ? '.' : ": $permiso."),
            'Conversa con la persona. Si debe poder hacerlo, dale el permiso en su rol.',
        );
    }

    private static function nombreDeDiferencia(mixed $clave): string
    {
        [$parte, $dato] = [...explode(':', self::texto($clave), 2), ''];

        return match ($parte) {
            'tasa' => 'la tasa de impuesto',
            'consumo' => 'el consumo',
            'descuento' => 'el descuento',
            'recargo' => 'el recargo al consumo',
            'icbper' => 'el impuesto a las bolsas',
            'total', 'importe_total' => 'el total',
            'linea' => 'el plato '.((int) $dato + 1),
            'pagos', 'cobro' => 'el pago',
            'propina' => 'la propina',
            'vuelto' => 'el vuelto',
            'emitido_en' => 'la hora del comprobante',
            'promocion' => 'la promoción',
            'cupon' => 'el cupón',
            'usos_de_promocion' => 'las veces que se puede usar la promoción',
            'canje' => 'el canje de puntos',
            'saldo_de_puntos' => 'los puntos del cliente',
            default => 'el cálculo',
        };
    }

    /** @param  non-empty-list<string>  $partes */
    private static function enumerar(array $partes): string
    {
        $ultima = array_pop($partes);

        return $partes === [] ? $ultima : implode(', ', $partes)." ni $ultima";
    }

    private static function soles(mixed $centimos): string
    {
        $monto = self::entero($centimos);

        return $monto === null ? 'un monto sin dato' : sprintf('%sS/ %s.%02d', $monto < 0 ? '-' : '', number_format(intdiv(abs($monto), 100)), abs($monto) % 100);
    }

    private static function cantidad(int $milesimas): string
    {
        $decimales = rtrim(sprintf('%03d', abs($milesimas) % 1000), '0');

        return ($milesimas < 0 ? '-' : '').number_format(intdiv(abs($milesimas), 1000)).($decimales === '' ? '' : ".$decimales");
    }

    private static function texto(mixed $valor): string
    {
        return is_string($valor) ? $valor : '';
    }

    private static function entero(mixed $valor): ?int
    {
        return is_int($valor) ? $valor : null;
    }
}
