export interface VentaPorHora {
  hora: number;
  venta_neta_cent: number;
  cuentas: number;
}

export interface PeriodoAnterior {
  desde: string;
  hasta: string;
  venta_neta_cent: number;
}

export interface VentaDelDia {
  dia: string;
  venta_neta_cent: number;
  cuentas: number;
  ticket_promedio_cent: number | null;
  frente_al_promedio_bp: number | null;
}

export interface ReporteDeResumen {
  venta_neta_cent: number;
  anterior: PeriodoAnterior | null;
  cuentas: number;
  ve_costos: boolean;
  costo_insumos_bp: number | null;
  venta_sin_costo_cent: number | null;
  meta_insumos_bp: number | null;
  costo_laboral_bp: number | null;
  meta_laboral_bp: number | null;
  cajas_abiertas: number;
  por_hora: VentaPorHora[];
  platos:
    | {
        producto_id: number;
        nombre: string;
        contribucion_cent: number;
        unidades_mil: number;
      }[]
    | null;
}

export interface PlatoVendido {
  producto_id: number | null;
  nombre: string;
  unidades_mil: number;
  venta_neta_cent: number;
}

export interface VentaPorPersona {
  usuario_id: number | null;
  nombre: string;
  venta_neta_cent: number;
  cuentas: number;
  ticket_promedio_cent: number | null;
}

export interface ReporteDeVentas {
  venta_neta_cent: number;
  cuentas: number;
  ticket_promedio_cent: number | null;
  items_por_cuenta_mil: number | null;
  recargo_cent: number;
  anterior: PeriodoAnterior | null;
  promedio_por_dia_cent: number | null;
  por_dia: VentaDelDia[];
  por_hora: VentaPorHora[];
  por_plato: PlatoVendido[];
  por_canal: { nombre: string; venta_neta_cent: number }[];
  por_persona: VentaPorPersona[];
}

export interface ReporteDeFormasDePago {
  cobrado_cent: number;
  propina_cent: number;
  cortesia_cent: number;
  datos: { nombre: string; importe_cent: number }[];
}

export interface LocalComparado {
  local_id: number;
  nombre: string;
  venta_neta_cent: number;
  cuentas: number;
  ticket_promedio_cent: number | null;
  costo_insumos_bp: number | null;
  meta_insumos_bp: number | null;
  costo_laboral_bp: number | null;
  auditoria_bp: number | null;
}

export interface ReporteDeRed {
  venta_neta_cent: number;
  ve_costos: boolean;
  locales: LocalComparado[];
}

export interface ReporteDeImpacto {
  estado: 'sin_ventas' | 'midiendo' | 'comparable';
  dias_de_base: number;
  dias_medidos: number;
  indicadores: { clave: string; base: number | null; ahora: number | null }[];
}

export const enCuentas = (cantidad: number): string =>
  `${String(cantidad)} ${Math.abs(cantidad) === 1 ? 'cuenta' : 'cuentas'}`;

export const enHora = (hora: number): string => `${String(hora).padStart(2, '0')}:00`;

export const cambioEnPuntosBasicos = (antes: number, ahora: number): number | null =>
  antes > 0 ? Math.round(((ahora - antes) / antes) * 1000) * 10 : null;
