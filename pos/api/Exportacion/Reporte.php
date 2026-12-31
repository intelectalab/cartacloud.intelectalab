<?php

namespace Pos\Api\Exportacion;

use Pos\Domain\Reportes\TipoDeDato as T;
use Pos\Infrastructure\Exportacion\Columna;

enum Reporte: string
{
    case Ventas = 'ventas';
    case FormasDePago = 'formas_pago';
    case Anulaciones = 'anulaciones';
    case Turnos = 'turnos';
    case Red = 'red';
    case Existencias = 'existencias';
    case Insumos = 'insumos';
    case Mermas = 'mermas';
    case Producciones = 'producciones';
    case Recepciones = 'recepciones';
    case Ordenes = 'ordenes_compra';
    case Cuentas = 'cuentas_por_pagar';
    case Proveedores = 'proveedores';
    case Margen = 'margen_carta';
    case IngenieriaDeMenu = 'ingenieria_menu';
    case CostoLaboral = 'costo_laboral';
    case Revisiones = 'revisiones';

    private const array CON_PERIODO = [
        self::Ventas, self::FormasDePago, self::Anulaciones, self::Turnos, self::Red, self::Mermas, self::Recepciones, self::Ordenes,
        self::IngenieriaDeMenu, self::CostoLaboral,
    ];

    private const array DE_LA_EMPRESA = [self::Red, self::Insumos, self::Proveedores];

    public function titulo(): string
    {
        return match ($this) {
            self::Ventas => 'Ventas',
            self::FormasDePago => 'Formas de pago',
            self::Anulaciones => 'Anulaciones',
            self::Turnos => 'Turnos de caja',
            self::Red => 'Comparación de locales',
            self::Existencias => 'Stock',
            self::Insumos => 'Insumos',
            self::Mermas => 'Mermas',
            self::Producciones => 'Producciones',
            self::Recepciones => 'Compras recibidas',
            self::Ordenes => 'Órdenes de compra',
            self::Cuentas => 'Cuentas por pagar',
            self::Proveedores => 'Proveedores',
            self::Margen => 'Margen de la carta',
            self::IngenieriaDeMenu => 'Ingeniería de menú',
            self::CostoLaboral => 'Costo laboral',
            self::Revisiones => 'Ventas por revisar',
        };
    }

    public function usaPeriodo(): bool
    {
        return in_array($this, self::CON_PERIODO, true);
    }

    public function esDeLaEmpresa(): bool
    {
        return in_array($this, self::DE_LA_EMPRESA, true);
    }

    /** @return list<array{string, string, string, list<Columna>}> */
    public function hojas(): array
    {
        $venta = [self::soles('Venta neta', 'venta_neta_cent'), self::entero('Cuentas', 'cuentas')];
        $conTicket = [...$venta, self::soles('Ticket promedio', 'ticket_promedio_cent')];

        return match ($this) {
            self::Ventas => [
                ['Por día', 'reportes/ventas', 'por_dia', [self::dia('Día', 'dia'), ...$conTicket, self::porcentaje('Frente al promedio', 'frente_al_promedio_bp')]],
                ['Por plato', 'reportes/ventas', 'por_plato', [self::texto('Plato', 'nombre'), self::cantidad('Unidades', 'unidades_mil'), self::soles('Venta neta', 'venta_neta_cent')]],
                ['Por canal', 'reportes/ventas', 'por_canal', [self::texto('Canal', 'nombre'), ...$conTicket]],
                ['Por persona', 'reportes/ventas', 'por_persona', [self::texto('Persona', 'nombre'), ...$conTicket]],
                ['Por hora', 'reportes/ventas', 'por_hora', [new Columna('Hora', 'hora', T::HoraDelDia), ...$venta]],
            ],
            self::FormasDePago => [
                ['Formas de pago', 'reportes/formas-pago', 'datos', [self::texto('Forma de pago', 'nombre'), self::soles('Importe', 'importe_cent')]],
            ],
            self::Anulaciones => [
                ['Por persona', 'reportes/anulaciones', 'personas', [
                    self::texto('Persona', 'nombre'), self::texto('Rol', 'rol'), self::entero('Platos pedidos', 'pedidos'),
                    self::porcentaje('Antes de cocina', 'antes_de_enviar_bp'), self::porcentaje('Después de cocina', 'despues_de_enviar_bp'),
                    self::porcentaje('Diferencia con el local', 'desviacion_bp'),
                ]],
                ['Por causa', 'reportes/causas-anulacion', 'causas', [
                    self::texto('Causa', 'nombre'), self::entero('Antes de cocina', 'antes_de_enviar'), self::entero('Después de cocina', 'despues_de_enviar'),
                ]],
            ],
            self::Turnos => [
                ['Turnos', 'turnos', 'datos', [
                    self::dia('Día', 'dia_operativo'), self::texto('Local', 'local'), self::texto('Caja', 'caja'),
                    self::texto('Estado', 'estado', ['abierto' => 'Abierto', 'cerrado_local' => 'Cerrado en el equipo', 'cerrado' => 'Cerrado']),
                    self::momento('Abrió el', 'abierto_en'), self::texto('Abrió', 'abrio'), self::momento('Cerró el', 'cerrado_en'), self::texto('Cerró', 'cerro'),
                    self::soles('Fondo', 'fondo_cent'), self::soles('Esperado', 'esperado_cent'), self::soles('Contado', 'declarado_cent'), self::soles('Diferencia', 'diferencia_cent'),
                ]],
            ],
            self::Red => [
                ['Locales', 'reportes/red', 'locales', [
                    self::texto('Local', 'nombre'), ...$conTicket, self::porcentaje('Costo de insumos', 'costo_insumos_bp'),
                    self::porcentaje('Meta de insumos', 'meta_insumos_bp'), self::porcentaje('Costo laboral', 'costo_laboral_bp'),
                ]],
            ],
            self::Existencias => [
                ['Stock', 'existencias', 'datos', [
                    self::texto('Insumo', 'nombre'), self::cantidad('Cantidad', 'cantidad_mil'), self::texto('Unidad', 'unidad_consumo'),
                    self::cantidad('Mínimo', 'stock_minimo_mil'),
                    new Columna('Costo por unidad', 'costo_promedio_mc', T::CostoFino), self::soles('Valor', 'valor_cent'),
                ]],
            ],
            self::Insumos => [
                ['Insumos', 'insumos', 'datos', [
                    self::texto('Insumo', 'nombre'), self::texto('Se compra por', 'unidad_compra'), self::texto('Se usa por', 'unidad_consumo'),
                    self::entero('Equivale a', 'factor_conversion'), self::texto('Es preparación', 'es_preparacion'),
                    self::cantidad('Stock mínimo', 'stock_minimo_mil'), self::texto('Activo', 'activo'),
                ]],
            ],
            self::Mermas => [
                ['Mermas', 'mermas', 'datos', [
                    self::momento('Fecha', 'ocurrido_en'), self::texto('Insumo', 'insumo'), self::texto('Plato', 'producto'), self::texto('Clase', 'clase', ['almacen' => 'De almacén', 'servicio' => 'De servicio']),
                    self::cantidad('Cantidad', 'cantidad_mil'), self::texto('Unidad', 'unidad_consumo'),
                    self::texto('Causa', 'causa', [
                        'vencimiento' => 'Se venció', 'dano' => 'Se dañó', 'robo' => 'Robo', 'error_comanda' => 'Error de comanda',
                        'cliente_cambio' => 'El cliente cambió de opinión', 'demora' => 'Demora', 'calidad' => 'Calidad', 'otro' => 'Otra causa',
                    ]),
                    self::texto('Detalle', 'detalle'), self::texto('Registró', 'registrado_por'), self::soles('Costo', 'costo_cent'),
                ]],
            ],
            self::Producciones => [
                ['Producciones', 'producciones', 'datos', [
                    self::momento('Fecha', 'creado_en'), self::texto('Preparación', 'insumo'), self::cantidad('Cantidad', 'cantidad_mil'),
                    self::texto('Unidad', 'unidad_consumo'), new Columna('Costo por unidad', 'costo_unit_mc', T::CostoFino),
                ]],
            ],
            self::Recepciones => [
                ['Compras', 'recepciones', 'datos', [
                    self::momento('Fecha', 'recibido_en'), self::texto('Proveedor', 'proveedor'),
                    self::texto('Comprobante', 'tipo_comprobante', ['factura' => 'Factura', 'boleta' => 'Boleta', 'sin_comprobante' => 'Sin comprobante']),
                    self::texto('Número', 'doc_proveedor'), self::entero('Insumos', 'lineas'), self::soles('Total', 'total_cent'),
                    self::texto('Pago', 'estado', ['por_pagar' => 'Por pagar', 'vencida' => 'Vencida', 'pagada' => 'Pagada']),
                ]],
            ],
            self::Ordenes => [
                ['Órdenes', 'ordenes-compra', 'datos', [
                    self::entero('Orden', 'numero'), self::momento('Fecha', 'creado_en'), self::texto('Proveedor', 'proveedor'),
                    self::texto('Estado', 'estado', ['emitida' => 'Por recibir', 'parcial' => 'Recibida en parte', 'recibida' => 'Recibida', 'cancelada' => 'Cancelada']),
                    self::dia('Entrega', 'entrega_en'), self::entero('Insumos', 'cantidad_de_insumos'), self::soles('Total', 'total_cent'),
                ]],
            ],
            self::Cuentas => [
                ['Por pagar', 'cuentas-por-pagar', 'datos', [
                    self::texto('Proveedor', 'proveedor'), self::texto('Comprobante', 'doc_proveedor'), self::momento('Compra', 'creado_en'), self::dia('Vence', 'vence_en'),
                    self::texto('Estado', 'estado', ['por_pagar' => 'Por pagar', 'vencida' => 'Vencida', 'pagada' => 'Pagada']),
                    self::soles('Monto', 'monto_cent'), self::soles('Falta pagar', 'saldo_cent'),
                ]],
                ['Por proveedor', 'reportes/cuentas-por-pagar', 'proveedores', [
                    self::texto('Proveedor', 'proveedor'), self::entero('Compras por pagar', 'cuentas'), self::soles('Falta pagar', 'saldo_cent'), self::soles('Vencido', 'vencido_cent'),
                ]],
            ],
            self::Proveedores => [
                ['Proveedores', 'proveedores', 'datos', [
                    self::texto('Proveedor', 'razon_social'), self::texto('RUC', 'ruc'), self::texto('Contacto', 'contacto'), self::texto('Teléfono', 'telefono'),
                    self::entero('Días de crédito', 'dias_credito'), self::texto('Activo', 'activo'),
                ]],
            ],
            self::Margen => [
                ['Margen', 'reportes/margen-carta', 'platos', [
                    self::texto('Plato', 'nombre'), self::texto('Categoría', 'categoria'), self::soles('Precio', 'precio_cent'), self::soles('Sin impuesto', 'valor_venta_cent'),
                    self::soles('Costo', 'costo_cent'), self::soles('Deja', 'contribucion_cent'), self::porcentaje('Margen', 'margen_bp'),
                ]],
            ],
            self::IngenieriaDeMenu => [
                ['Platos', 'reportes/ingenieria-menu', 'platos', [
                    self::texto('Plato', 'nombre'), self::cantidad('Unidades', 'unidades_mil'), self::soles('Deja por unidad', 'contribucion_unit_cent'),
                    self::soles('Deja en total', 'contribucion_total_cent'),
                    self::texto('Grupo', 'cuadrante', ['estrella' => 'Estrella', 'caballo_de_batalla' => 'Caballo de batalla', 'rompecabezas' => 'Rompecabezas', 'perro' => 'Perro']),
                ]],
            ],
            self::CostoLaboral => [
                ['Personas', 'reportes/costo-laboral', 'personas', [
                    self::texto('Persona', 'nombre'), self::texto('Puesto', 'puesto'), self::texto('Local', 'local'),
                    new Columna('Horas programadas', 'programado_seg', T::Horas), new Columna('Horas trabajadas', 'trabajado_seg', T::Horas),
                    self::soles('Costo programado', 'costo_programado_cent'), self::soles('Costo real', 'costo_real_cent'),
                ]],
            ],
            self::Revisiones => [
                ['Por revisar', 'revisiones', 'datos', [
                    self::momento('Fecha', 'creado_en'), self::texto('Local', 'local'), self::texto('Qué es', 'titulo'), self::texto('Qué pasó', 'que_paso'),
                    self::momento('Resuelto el', 'resuelto_en'), self::texto('Resolvió', 'resuelto_por'), self::texto('Nota', 'nota'),
                ]],
            ],
        };
    }

    /** @param  array<string, string>  $nombres */
    private static function texto(string $titulo, string $campo, array $nombres = []): Columna
    {
        return new Columna($titulo, $campo, T::Texto, $nombres);
    }

    private static function entero(string $titulo, string $campo): Columna
    {
        return new Columna($titulo, $campo, T::Entero);
    }

    private static function soles(string $titulo, string $campo): Columna
    {
        return new Columna($titulo, $campo, T::Soles);
    }

    private static function cantidad(string $titulo, string $campo): Columna
    {
        return new Columna($titulo, $campo, T::Milesimas);
    }

    private static function porcentaje(string $titulo, string $campo): Columna
    {
        return new Columna($titulo, $campo, T::Porcentaje);
    }

    private static function dia(string $titulo, string $campo): Columna
    {
        return new Columna($titulo, $campo, T::Dia);
    }

    private static function momento(string $titulo, string $campo): Columna
    {
        return new Columna($titulo, $campo, T::Momento);
    }
}
