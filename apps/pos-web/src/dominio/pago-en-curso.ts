import type { FormaDePago } from '../datos/tipos';
import type { PagoPedido, TarjetaDePago } from './caja';

export interface PagoEnCurso {
  pagos: PagoPedido[];
  entregadoCent: number;
}

export const PAGO_VACIO: PagoEnCurso = { pagos: [], entregadoCent: 0 };

const suma = (pagos: readonly PagoPedido[], elegir: (pago: PagoPedido) => boolean): number =>
  pagos.filter(elegir).reduce((total, { montoCent }) => total + montoCent, 0);

const efectivoDe = (pagos: readonly PagoPedido[]) =>
  suma(pagos, ({ forma }) => forma === 'efectivo');

export const faltaCent = (importeCent: number, { pagos }: PagoEnCurso): number =>
  importeCent - suma(pagos, ({ esPropina }) => !esPropina);

export const vueltoCent = ({ pagos, entregadoCent }: PagoEnCurso): number =>
  Math.max(0, entregadoCent - efectivoDe(pagos));

function acumular(pagos: readonly PagoPedido[], nuevo: PagoPedido): PagoPedido[] {
  const igual = pagos.find(
    ({ forma, esPropina, tarjeta }) =>
      forma === nuevo.forma &&
      esPropina === nuevo.esPropina &&
      tarjeta?.codigo === nuevo.tarjeta?.codigo,
  );
  return igual
    ? pagos.map((pago) =>
        pago === igual ? { ...pago, montoCent: pago.montoCent + nuevo.montoCent } : pago,
      )
    : [...pagos, nuevo];
}

export function sumarPago(
  pago: PagoEnCurso,
  importeCent: number,
  forma: FormaDePago,
  montoCent: number,
  tarjeta?: TarjetaDePago,
): PagoEnCurso {
  const montoQueCuenta = Math.min(montoCent, faltaCent(importeCent, pago));
  if (montoQueCuenta <= 0) return pago;
  return {
    pagos: acumular(pago.pagos, {
      forma,
      montoCent: montoQueCuenta,
      esPropina: false,
      ...(tarjeta ? { tarjeta } : {}),
    }),
    entregadoCent: pago.entregadoCent + (forma === 'efectivo' ? montoCent : 0),
  };
}

export function sumarPropina(
  pago: PagoEnCurso,
  forma: FormaDePago,
  montoCent: number,
): PagoEnCurso {
  const pagos = acumular(pago.pagos, { forma, montoCent, esPropina: true });
  return { pagos, entregadoCent: Math.max(pago.entregadoCent, efectivoDe(pagos)) };
}

export function quitarPago(pago: PagoEnCurso, quitado: PagoPedido): PagoEnCurso {
  const pagos = pago.pagos.filter((otro) => otro !== quitado);
  if (quitado.forma !== 'efectivo') return { ...pago, pagos };
  return { pagos, entregadoCent: efectivoDe(pagos) };
}
