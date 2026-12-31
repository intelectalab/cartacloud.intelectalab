import { sumar } from '@cartacloud/dominio-ts';
import { ErrorDelPos } from '../datos/error-del-pos';
import type { DiferenciaPorForma, FormaDePago, TipoDeMovimiento } from '../datos/tipos';

export interface TarjetaDePago {
  codigo: string;
  sinRed: boolean;
}

export interface PagoPedido {
  forma: FormaDePago;
  montoCent: number;
  esPropina: boolean;
  tarjeta?: TarjetaDePago;
}

export const FORMAS_DEL_ARQUEO = [
  'efectivo',
  'tarjeta',
  'yape',
  'plin',
  'transferencia',
  'tarjeta_regalo',
] as const satisfies readonly FormaDePago[];

export const FORMAS_DE_COBRO = [
  'efectivo',
  'tarjeta',
  'yape',
  'plin',
  'transferencia',
] as const satisfies readonly FormaDePago[];

export type MontosPorForma = Partial<Record<FormaDePago, number>>;

export const esMonto = (valor: number): boolean => Number.isSafeInteger(valor) && valor >= 0;

const sumarPagos = (pagos: readonly PagoPedido[], elegir: (pago: PagoPedido) => boolean): number =>
  sumar(...pagos.filter(elegir).map(({ montoCent }) => montoCent));

export function calcularCobro(
  cuentaCent: number,
  pagos: readonly PagoPedido[],
  recibidoCent: number | null,
): { propinaCent: number; vueltoCent: number } {
  if (pagos.some(({ montoCent }) => !esMonto(montoCent) || montoCent === 0)) {
    throw new ErrorDelPos('monto_invalido');
  }
  const seAdmite = ({ forma, esPropina, tarjeta }: PagoPedido) =>
    forma === 'tarjeta_regalo'
      ? tarjeta !== undefined && !esPropina
      : FORMAS_DE_COBRO.some((admitida) => admitida === forma);
  if (!pagos.every(seAdmite)) {
    throw new ErrorDelPos('forma_no_disponible');
  }
  if (sumarPagos(pagos, ({ esPropina }) => !esPropina) !== cuentaCent) {
    throw new ErrorDelPos('pagos_no_cuadran');
  }
  const efectivo = sumarPagos(pagos, ({ forma }) => forma === 'efectivo');
  if (efectivo === 0 && recibidoCent !== null) throw new ErrorDelPos('recibido_sin_efectivo');
  if (recibidoCent !== null && !esMonto(recibidoCent)) throw new ErrorDelPos('monto_invalido');
  if ((recibidoCent ?? 0) < efectivo) throw new ErrorDelPos('efectivo_insuficiente');
  return {
    propinaCent: sumarPagos(pagos, ({ esPropina }) => esPropina),
    vueltoCent: (recibidoCent ?? 0) - efectivo,
  };
}

export function esperadoPorForma(
  fondoCent: number,
  pagos: readonly { forma: FormaDePago; montoCent: number }[],
  movimientos: readonly { tipo: TipoDeMovimiento; montoCent: number }[],
): Record<FormaDePago, number> {
  const esperado: Record<FormaDePago, number> = {
    efectivo: sumar(
      fondoCent,
      ...movimientos.map(({ tipo, montoCent }) => (tipo === 'egreso' ? -montoCent : montoCent)),
    ),
    tarjeta: 0,
    yape: 0,
    plin: 0,
    transferencia: 0,
    tarjeta_regalo: 0,
    cortesia: 0,
  };
  for (const { forma, montoCent } of pagos) esperado[forma] = sumar(esperado[forma], montoCent);
  return esperado;
}

export function compararArqueo(
  esperado: MontosPorForma,
  declarado: MontosPorForma,
): DiferenciaPorForma[] {
  return FORMAS_DEL_ARQUEO.map((formaPago) => {
    const declaradoCent = declarado[formaPago];
    if (declaradoCent === undefined) throw new ErrorDelPos('forma_sin_declarar');
    if (!esMonto(declaradoCent)) throw new ErrorDelPos('monto_invalido');
    return { formaPago, esperadoCent: esperado[formaPago] ?? 0, declaradoCent };
  });
}

export const faltanteDe = (detalle: readonly DiferenciaPorForma[]): number =>
  sumar(
    ...detalle.map(({ esperadoCent, declaradoCent }) => Math.max(0, esperadoCent - declaradoCent)),
  );
