import { CalculoInvalido } from './calculo-invalido.ts';
import { multiplicar, sumar, verificar } from './entero-exacto.ts';
import { dividirRedondeando } from './redondeo.ts';

const MILESIMAS_POR_UNIDAD = 1000;
const PUNTOS_BASICOS_POR_ENTERO = 10000;

export type AfectacionIgv = '10' | '20' | '30';

export interface LineaPorCalcular {
  readonly precioUnitCent: number;
  readonly cantidadMil: number;
  readonly descuentoCent: number;
  readonly afectacionIgv: string;
  readonly tasaBp: number;
}

export interface LineaCalculada {
  readonly totalCent: number;
  readonly valorVentaCent: number;
  readonly igvCent: number;
  readonly afectacion: AfectacionIgv;
}

export function calcularLinea(linea: LineaPorCalcular): LineaCalculada {
  const afectacion = validar(linea);
  const importe = dividirRedondeando(
    multiplicar(linea.precioUnitCent, linea.cantidadMil),
    MILESIMAS_POR_UNIDAD,
  );
  if (linea.descuentoCent > importe) {
    throw new CalculoInvalido('descuento_excede_importe');
  }

  const totalCent = importe - linea.descuentoCent;
  const valorVentaCent =
    afectacion === '10'
      ? dividirRedondeando(
          multiplicar(totalCent, PUNTOS_BASICOS_POR_ENTERO),
          sumar(PUNTOS_BASICOS_POR_ENTERO, linea.tasaBp),
        )
      : totalCent;

  return { totalCent, valorVentaCent, igvCent: totalCent - valorVentaCent, afectacion };
}

function validar(linea: LineaPorCalcular): AfectacionIgv {
  const { precioUnitCent, cantidadMil, descuentoCent, afectacionIgv, tasaBp } = linea;
  [precioUnitCent, cantidadMil, descuentoCent, tasaBp].forEach(verificar);

  if (!esAfectacion(afectacionIgv)) {
    throw new CalculoInvalido('afectacion_desconocida');
  }
  if (cantidadMil <= 0) {
    throw new CalculoInvalido('cantidad_invalida');
  }
  if (precioUnitCent < 0 || descuentoCent < 0) {
    throw new CalculoInvalido('importe_negativo');
  }
  if (afectacionIgv === '10' ? tasaBp <= 0 : tasaBp !== 0) {
    throw new CalculoInvalido('tasa_invalida');
  }
  return afectacionIgv;
}

function esAfectacion(codigo: string): codigo is AfectacionIgv {
  return codigo === '10' || codigo === '20' || codigo === '30';
}
