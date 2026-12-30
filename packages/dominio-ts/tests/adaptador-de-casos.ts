import {
  CalculoInvalido,
  calcularComprobante,
  dividirEnPartes,
  type BaseDeRecargo,
  type CodigoDeRechazo,
} from '../src/index.ts';

export interface LineaDeCaso {
  precio_unit_cent: number;
  cantidad_mil: number;
  descuento_cent: number;
  afectacion_igv: string;
  tasa_bp: number;
}

export interface EntradaDeComprobante {
  lineas: LineaDeCaso[];
  bolsas: number;
  icbper_monto_cent: number;
  recargo: { base: BaseDeRecargo; bp: number } | null;
}

export interface EntradaDeDivision {
  total_cent: number;
  partes: number;
}

export interface ComprobanteEsperado {
  lineas: { total_cent: number; valor_venta_cent: number; igv_cent: number }[];
  totales: {
    total_gravado_cent: number;
    total_exonerado_cent: number;
    total_inafecto_cent: number;
    total_igv_cent: number;
    total_icbper_cent: number;
    total_recargo_cent: number;
    importe_total_cent: number;
  };
}

export type Resultado =
  { esperado: ComprobanteEsperado | { partes_cent: number[] } } | { rechazo: CodigoDeRechazo };

export type CasoDeCalculo =
  | { operacion: 'comprobante'; entrada: EntradaDeComprobante }
  | { operacion: 'division'; entrada: EntradaDeDivision };

export function resolver(caso: CasoDeCalculo): Resultado {
  try {
    return {
      esperado:
        caso.operacion === 'comprobante'
          ? resolverComprobante(caso.entrada)
          : { partes_cent: dividirEnPartes(caso.entrada.total_cent, caso.entrada.partes) },
    };
  } catch (error) {
    if (error instanceof CalculoInvalido) {
      return { rechazo: error.codigo };
    }
    throw error;
  }
}

export function resolverComprobante(entrada: EntradaDeComprobante): ComprobanteEsperado {
  const calculado = calcularComprobante({
    lineas: entrada.lineas.map((linea) => ({
      precioUnitCent: linea.precio_unit_cent,
      cantidadMil: linea.cantidad_mil,
      descuentoCent: linea.descuento_cent,
      afectacionIgv: linea.afectacion_igv,
      tasaBp: linea.tasa_bp,
    })),
    bolsas: entrada.bolsas,
    icbperMontoCent: entrada.icbper_monto_cent,
    recargo: entrada.recargo,
  });

  return {
    lineas: calculado.lineas.map((linea) => ({
      total_cent: linea.totalCent,
      valor_venta_cent: linea.valorVentaCent,
      igv_cent: linea.igvCent,
    })),
    totales: {
      total_gravado_cent: calculado.totalGravadoCent,
      total_exonerado_cent: calculado.totalExoneradoCent,
      total_inafecto_cent: calculado.totalInafectoCent,
      total_igv_cent: calculado.totalIgvCent,
      total_icbper_cent: calculado.totalIcbperCent,
      total_recargo_cent: calculado.totalRecargoCent,
      importe_total_cent: calculado.importeTotalCent,
    },
  };
}
