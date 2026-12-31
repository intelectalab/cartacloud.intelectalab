import { describe, expect, it } from 'vitest';
import { calcularCobro } from '../src/dominio/caja';
import {
  faltaCent,
  PAGO_VACIO,
  quitarPago,
  sumarPago,
  sumarPropina,
  vueltoCent,
} from '../src/dominio/pago-en-curso';

describe('pago en curso', () => {
  it('lo que sobra en efectivo es vuelto y no paga de más', () => {
    const pago = sumarPago(sumarPago(PAGO_VACIO, 5000, 'yape', 2000), 5000, 'efectivo', 5000);
    expect(faltaCent(5000, pago)).toBe(0);
    expect(vueltoCent(pago)).toBe(2000);
    expect(calcularCobro(5000, pago.pagos, pago.entregadoCent)).toEqual({
      propinaCent: 0,
      vueltoCent: 2000,
    });
  });

  it('con tarjeta no se cobra más que la cuenta', () => {
    expect(sumarPago(PAGO_VACIO, 5000, 'tarjeta', 9000).pagos[0]?.montoCent).toBe(5000);
  });

  it('la propina en efectivo sale del vuelto y, si no alcanza, se entrega aparte', () => {
    const pago = sumarPago(PAGO_VACIO, 5000, 'efectivo', 6000);
    expect(vueltoCent(sumarPropina(pago, 'efectivo', 400))).toBe(600);
    const mayor = sumarPropina(pago, 'efectivo', 1500);
    expect([mayor.entregadoCent, vueltoCent(mayor)]).toEqual([6500, 0]);
  });

  it('quitar el efectivo quita también lo entregado', () => {
    const pago = sumarPago(PAGO_VACIO, 5000, 'efectivo', 10000);
    const [unico] = pago.pagos;
    expect(unico && quitarPago(pago, unico)).toEqual(PAGO_VACIO);
  });
});
