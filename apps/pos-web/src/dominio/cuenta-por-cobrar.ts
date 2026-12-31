import {
  calcularComprobante,
  dividirEnPartes,
  sumar,
  type ComprobanteCalculado,
} from '@cartacloud/dominio-ts';
import { ErrorDelPos } from '../datos/error-del-pos';
import type { LineaDeComprobante, PromocionAplicada } from '../datos/tipos';
import type { Parametros } from '../parametros';
import type { TasaAplicable } from './impuestos';
import type { Ofertas } from './promociones';
import {
  calcularConTasa,
  lineasParaComprobante,
  totalesDe,
  type CuentaPorSumar,
  type LineaConTotal,
} from './totales';

export interface CuentaValorizada {
  lineas: LineaConTotal[];
  lineasDeVenta: LineaDeComprobante[];
  brutoCent: number;
  descuentoCent: number;
  consumoCent: number;
  recargoCent: number;
  icbperCent: number;
  totalCent: number;
  promociones: PromocionAplicada[];
}

export interface ParteDeComprobante {
  lineas: LineaDeComprobante[];
  calculado: ComprobanteCalculado;
}

interface Condiciones {
  cuenta: CuentaPorSumar;
  ofertas?: Ofertas;
  bolsas: number;
  montoPorBolsaCent: number;
  recargoBp: number;
  tasa: TasaAplicable;
  parametros: Parametros;
}

export function valorizar({
  cuenta,
  ofertas,
  bolsas,
  montoPorBolsaCent,
  recargoBp,
  tasa,
  parametros,
}: Condiciones): CuentaValorizada {
  if (cuenta.lineas.length === 0) throw new ErrorDelPos('cuenta_vacia');
  const { lineas, brutoCent, descuentoCent, consumoCent, promociones } = totalesDe(cuenta, ofertas);
  const lineasDeVenta = lineasParaComprobante(lineas, tasa.tasaBp, 'sumado');
  const calculado = calcularComprobante({
    lineas: lineasDeVenta,
    bolsas,
    icbperMontoCent: montoPorBolsaCent,
    recargo: recargoBp === 0 ? null : { base: parametros.recargoSobre, bp: recargoBp },
  });
  return {
    lineas,
    lineasDeVenta,
    brutoCent,
    descuentoCent,
    consumoCent,
    recargoCent: calculado.totalRecargoCent,
    icbperCent: calculado.totalIcbperCent,
    totalCent: calculado.importeTotalCent,
    promociones,
  };
}

export const partesIguales = (totalCent: number, cantidad: number): number[] =>
  cantidad === 1 ? [totalCent] : dividirEnPartes(totalCent, cantidad);

export function comprobantesDe(
  valorizada: CuentaValorizada,
  cantidad: number,
  { bolsas, montoPorBolsaCent, tasa, parametros }: Condiciones,
): ParteDeComprobante[] {
  if (cantidad === 1) {
    const lineas = lineasParaComprobante(
      valorizada.lineas.filter(({ linea }) => linea.cortesia === null),
      tasa.tasaBp,
      parametros.modificadorEnComprobante,
    );
    return [conRecargo(lineas, valorizada.recargoCent, bolsas, montoPorBolsaCent)];
  }
  if (bolsas > 0) throw new ErrorDelPos('division_invalida');
  const [afectacionIgv, ...otras] = new Set(
    valorizada.lineas
      .filter(({ linea }) => linea.cortesia === null)
      .map(({ linea }) => linea.afectacionIgv),
  );
  if (afectacionIgv === undefined || otras.length > 0) {
    throw new ErrorDelPos('afectaciones_mixtas');
  }
  const recargos =
    valorizada.recargoCent < cantidad
      ? partesIguales(valorizada.totalCent, cantidad).map((_, i) =>
          i === cantidad - 1 ? valorizada.recargoCent : 0,
        )
      : partesIguales(valorizada.recargoCent, cantidad);
  return partesIguales(valorizada.totalCent, cantidad).map((importeCent, i) => {
    const recargoCent = recargos[i] ?? 0;
    const consumo = calcularConTasa(
      parametros.descripcionAlDividirPorMonto,
      {
        precioUnitCent: importeCent - recargoCent,
        cantidadMil: 1000,
        descuentoCent: 0,
        afectacionIgv,
      },
      tasa.tasaBp,
    );
    return conRecargo([consumo], recargoCent, 0, 0);
  });
}

function conRecargo(
  lineas: LineaDeComprobante[],
  totalRecargoCent: number,
  bolsas: number,
  icbperMontoCent: number,
): ParteDeComprobante {
  const calculado = calcularComprobante({ lineas, bolsas, icbperMontoCent, recargo: null });
  return {
    lineas,
    calculado: {
      ...calculado,
      totalRecargoCent,
      importeTotalCent: sumar(calculado.importeTotalCent, totalRecargoCent),
    },
  };
}
