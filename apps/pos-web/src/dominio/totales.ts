import {
  calcularCombo,
  calcularLinea,
  cocienteEntero,
  dividirRedondeando,
  multiplicar,
  sumar,
} from '@cartacloud/dominio-ts';
import type {
  Cuenta,
  Descuento,
  Linea,
  LineaDeComprobante,
  PromocionAplicada,
} from '../datos/tipos';
import type { Parametros } from '../parametros';
import { promocionesPara, type Ofertas } from './promociones';

const PUNTOS_BASICOS = 10_000;
const GRAVADO = '10';
const EXONERADO = '20';

export interface LineaConTotal {
  linea: Linea;
  importeCent: number;
  descuentoCent: number;
  totalCent: number;
}

export interface Totales {
  lineas: LineaConTotal[];
  brutoCent: number;
  descuentoCent: number;
  consumoCent: number;
  promociones: PromocionAplicada[];
}

type ConOpciones = Pick<Linea, 'precioCent' | 'modificadores' | 'componentes'>;

export const precioConOpciones = ({
  precioCent,
  modificadores,
  componentes,
}: ConOpciones): number => {
  const opciones = (componenteId?: string) =>
    modificadores
      .filter(({ lineaComponenteId }) => lineaComponenteId === componenteId)
      .map((elegido) => elegido.precioCent);
  return componentes.length === 0
    ? sumar(precioCent, ...opciones())
    : calcularCombo(
        precioCent,
        opciones(),
        componentes.map(({ id, cantidadMil, recargoCent }) => ({
          cantidadMil,
          recargoCent,
          opcionesCent: opciones(id),
        })),
      ).precioUnitCent;
};

const importeDe = (precioUnitCent: number, cantidadMil: number): number =>
  calcularLinea({
    precioUnitCent,
    cantidadMil,
    descuentoCent: 0,
    afectacionIgv: EXONERADO,
    tasaBp: 0,
  }).totalCent;

export const importeDeLinea = (linea: Linea): number =>
  importeDe(precioConOpciones(linea), linea.cantidadMil);

export function montoDelDescuento(descuento: Descuento | null, importeCent: number): number {
  if (descuento === null) return 0;
  const monto =
    descuento.tipo === 'monto'
      ? descuento.valor
      : dividirRedondeando(multiplicar(importeCent, descuento.valor), PUNTOS_BASICOS);
  return Math.min(monto, importeCent);
}

export function repartir(totalCent: number, pesos: readonly number[]): number[] {
  const suma = sumar(...pesos);
  if (suma === 0) return pesos.map(() => 0);
  const partes = pesos.map((peso) => cocienteEntero(multiplicar(totalCent, peso), suma));
  let resto = totalCent - sumar(...partes);
  for (let i = partes.length - 1; i >= 0 && resto > 0; i--) {
    const agregado = Math.min(resto, (pesos[i] ?? 0) - (partes[i] ?? 0));
    partes[i] = (partes[i] ?? 0) + agregado;
    resto -= agregado;
  }
  return partes;
}

export type CuentaPorSumar = Pick<Cuenta, 'lineas' | 'descuento'> &
  Partial<Pick<Cuenta, 'canal' | 'cupones'>>;

export function totalesDe(cuenta: CuentaPorSumar, ofertas?: Ofertas): Totales {
  const { lineas, descuento } = cuenta;
  const propias = lineas.map((linea) => {
    const importeCent = importeDeLinea(linea);
    return {
      linea,
      importeCent,
      propio:
        linea.cortesia === null ? montoDelDescuento(linea.descuento, importeCent) : importeCent,
    };
  });
  const netos = propias.map(({ importeCent, propio }) => importeCent - propio);
  const deLaCuenta = repartir(montoDelDescuento(descuento, sumar(...netos)), netos);
  const manuales = propias.map(({ propio }, i) => propio + (deLaCuenta[i] ?? 0));
  const { promociones, porLinea } = promocionesPara(
    cuenta,
    propias.map(({ linea }, i) => {
      const precioUnitCent = precioConOpciones(linea);
      return {
        linea,
        precioUnitCent,
        extrasCent: precioUnitCent - linea.precioCent,
        descuentoManualCent: manuales[i] ?? 0,
      };
    }),
    ofertas,
  );
  const conTotal = propias.map(({ linea, importeCent }, i) => {
    const descuentoCent = (manuales[i] ?? 0) + (porLinea[i] ?? 0);
    return { linea, importeCent, descuentoCent, totalCent: importeCent - descuentoCent };
  });
  const brutoCent = sumar(...conTotal.map(({ importeCent }) => importeCent));
  const descuentoCent = sumar(...conTotal.map((linea) => linea.descuentoCent));
  return {
    lineas: conTotal,
    brutoCent,
    descuentoCent,
    consumoCent: brutoCent - descuentoCent,
    promociones,
  };
}

export const superaElTope = (descuentoCent: number, importeCent: number, topeBp: number): boolean =>
  descuentoCent > dividirRedondeando(multiplicar(importeCent, topeBp), PUNTOS_BASICOS);

export function calcularConTasa(
  descripcion: string,
  datos: Pick<
    LineaDeComprobante,
    'precioUnitCent' | 'cantidadMil' | 'descuentoCent' | 'afectacionIgv'
  >,
  tasaBp: number,
): LineaDeComprobante {
  const tasa = datos.afectacionIgv === GRAVADO ? tasaBp : 0;
  const { totalCent, valorVentaCent, igvCent } = calcularLinea({ ...datos, tasaBp: tasa });
  return { descripcion, ...datos, tasaBp: tasa, totalCent, valorVentaCent, igvCent };
}

export function lineasParaComprobante(
  lineas: readonly LineaConTotal[],
  tasaBp: number,
  modo: Parametros['modificadorEnComprobante'],
): LineaDeComprobante[] {
  return lineas.flatMap(({ linea, descuentoCent }) => {
    const { nombre, cantidadMil, afectacionIgv, precioCent, modificadores } = linea;
    if (modo === 'sumado' || linea.componentes.length > 0) {
      const precioUnitCent = precioConOpciones(linea);
      return [
        calcularConTasa(
          nombre,
          { precioUnitCent, cantidadMil, descuentoCent, afectacionIgv },
          tasaBp,
        ),
      ];
    }
    let porDescontar = descuentoCent;
    return [
      { nombre, precioCent },
      ...modificadores.filter((elegido) => elegido.precioCent > 0),
    ].map((parte) => {
      const descontado = Math.min(porDescontar, importeDe(parte.precioCent, cantidadMil));
      porDescontar -= descontado;
      return calcularConTasa(
        parte.nombre,
        {
          precioUnitCent: parte.precioCent,
          cantidadMil,
          descuentoCent: descontado,
          afectacionIgv,
        },
        tasaBp,
      );
    });
  });
}
