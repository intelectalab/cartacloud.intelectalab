import { describe, expect, it } from 'vitest';
import { calcularCobro, compararArqueo, esperadoPorForma, faltanteDe } from '../src/dominio/caja';
import { diaOperativo, fechaEn } from '../src/dominio/fechas';
import { montoPorBolsa, tasaVigente } from '../src/dominio/impuestos';
import { lineasParaComprobante, repartir, superaElTope, totalesDe } from '../src/dominio/totales';
import { estadoDelReloj } from '../src/dominio/reloj';
import { PARAMETROS } from '../src/parametros';
import type { Descuento, FormaDePago } from '../src/datos/tipos';
import { linea } from './apoyo/datos';

const LIMA = 'America/Lima';
const pago = (forma: FormaDePago, montoCent: number, esPropina = false) => ({
  forma,
  montoCent,
  esPropina,
});
const porcentaje = (valor: number): Descuento => ({
  tipo: 'porcentaje',
  valor,
  topeBp: 0,
  aplicadoPor: 1,
  autorizacionId: null,
});
const monto = (valor: number): Descuento => ({ ...porcentaje(valor), tipo: 'monto' });

describe('fechas', () => {
  it('antes de la hora de corte sigue siendo el día anterior', () => {
    expect(diaOperativo(new Date('2026-12-06T06:30:00Z'), LIMA, '05:00')).toBe('2026-12-05');
    expect(diaOperativo(new Date('2026-12-06T10:00:00Z'), LIMA, '05:00')).toBe('2026-12-06');
  });

  it('cruza el fin de año sin perder el día', () => {
    expect(diaOperativo(new Date('2027-01-01T06:00:00Z'), LIMA, '05:00:00')).toBe('2026-12-31');
  });

  it('la fecha de emisión es la del calendario', () => {
    expect(fechaEn(new Date('2026-12-06T06:30:00Z'), LIMA)).toBe('2026-12-06');
  });
});

describe('impuestos', () => {
  const regimenes = [{ regimen: 'restaurante_mype', vigenteDesde: '2026-01-01' }];
  const tasa = (regimen: string, desde: string, hasta: string | null, bp: number) => ({
    regimen,
    vigenteDesde: desde,
    vigenteHasta: hasta,
    tasaBp: bp,
    montoUnidadCent: null,
  });
  const tasas = [
    tasa('restaurante_mype', '2026-01-01', '2026-12-31', 1050),
    tasa('restaurante_mype', '2027-01-01', '2027-12-31', 1500),
    tasa('general', '2011-03-01', null, 1800),
  ];

  it('cambia de tasa a la medianoche del cambio de año', () => {
    expect(tasaVigente('2026-12-31', regimenes, tasas)).toEqual({
      regimen: 'restaurante_mype',
      tasaBp: 1050,
    });
    expect(tasaVigente('2027-01-01', regimenes, tasas)?.tasaBp).toBe(1500);
  });

  it('usa el régimen que ya empezó', () => {
    const cambio = [...regimenes, { regimen: 'general', vigenteDesde: '2027-03-01' }];
    expect(tasaVigente('2027-02-28', cambio, tasas)?.tasaBp).toBe(1500);
    expect(tasaVigente('2027-03-01', cambio, tasas)?.tasaBp).toBe(1800);
  });

  it('sin una tasa vigente no inventa ninguna', () => {
    expect(tasaVigente('2028-01-01', regimenes, tasas)).toBeNull();
    expect(montoPorBolsa('2026-12-31', tasas)).toBeNull();
  });
});

describe('totales', () => {
  it('suma opciones con precio y aplica el descuento de la línea', () => {
    const totales = totalesDe({
      lineas: [
        linea({
          precioCent: 3200,
          cantidadMil: 2000,
          modificadores: [{ modificadorId: 1, nombre: 'Extra', precioCent: 300 }],
          descuento: porcentaje(1000),
        }),
      ],
      descuento: null,
    });
    expect(totales).toMatchObject({ brutoCent: 7000, descuentoCent: 700, consumoCent: 6300 });
  });

  it('reparte el descuento de la cuenta sin perder un céntimo', () => {
    const totales = totalesDe({
      lineas: [
        linea({ precioCent: 1000 }),
        linea({ precioCent: 1000 }),
        linea({ precioCent: 1000 }),
      ],
      descuento: monto(100),
    });
    expect(totales.consumoCent).toBe(2900);
    expect(totales.lineas.map(({ descuentoCent }) => descuentoCent)).toEqual([33, 33, 34]);
  });

  it('el redondeo al céntimo no hace pasar el tope', () => {
    expect(superaElTope(81, 805, 1000)).toBe(false);
    expect(superaElTope(82, 805, 1000)).toBe(true);
  });

  it('nunca descuenta de una línea más de lo que cuesta', () => {
    expect(repartir(5, [1, 1, 4])).toEqual([0, 1, 4]);
    for (let total = 0; total <= 60; total++) {
      const pesos = [1, 7, 0, 23, 29];
      const partes = repartir(total, pesos);
      expect(partes.reduce((suma, parte) => suma + parte, 0)).toBe(total);
      partes.forEach((parte, i) => {
        expect(parte).toBeGreaterThanOrEqual(0);
        expect(parte).toBeLessThanOrEqual(pesos[i] ?? 0);
      });
    }
  });

  it('la opción con precio va sumada o en línea aparte, con el mismo total', () => {
    const { lineas } = totalesDe({
      lineas: [
        linea({
          precioCent: 1000,
          cantidadMil: 2000,
          modificadores: [
            { modificadorId: 1, nombre: 'Extra', precioCent: 500 },
            { modificadorId: 2, nombre: 'Término medio', precioCent: 0 },
          ],
          descuento: monto(2500),
        }),
      ],
      descuento: null,
    });
    const sumado = lineasParaComprobante(lineas, 1050, 'sumado');
    const aparte = lineasParaComprobante(lineas, 1050, 'linea_aparte');
    expect(sumado).toHaveLength(1);
    expect(aparte.map(({ descripcion }) => descripcion)).toEqual(['Lomo saltado', 'Extra']);
    const total = (partes: { totalCent: number }[]) =>
      partes.reduce((suma, parte) => suma + parte.totalCent, 0);
    expect(total(sumado)).toBe(500);
    expect(total(aparte)).toBe(500);
  });

  it('lo exonerado va sin tasa', () => {
    const { lineas } = totalesDe({ lineas: [linea({ afectacionIgv: '20' })], descuento: null });
    expect(lineasParaComprobante(lineas, 1050, 'sumado')[0]).toMatchObject({
      tasaBp: 0,
      igvCent: 0,
    });
  });
});

describe('cobro', () => {
  it('el vuelto sale solo del efectivo y la propina va aparte', () => {
    expect(
      calcularCobro(
        5000,
        [pago('yape', 2000), pago('efectivo', 3000), pago('efectivo', 200, true)],
        5000,
      ),
    ).toEqual({ propinaCent: 200, vueltoCent: 1800 });
  });

  it.each([
    ['pagos_no_cuadran', [pago('yape', 4000)], null],
    ['efectivo_insuficiente', [pago('efectivo', 5000)], 4000],
    ['efectivo_insuficiente', [pago('efectivo', 5000)], null],
    ['recibido_sin_efectivo', [pago('yape', 5000)], 5000],
    ['monto_invalido', [pago('yape', 5000), pago('plin', 0)], null],
    ['forma_no_disponible', [pago('cortesia', 5000)], null],
  ])('rechaza con %s', (codigo, pagos, recibido) => {
    expect(() => calcularCobro(5000, pagos, recibido)).toThrow(codigo);
  });
});

describe('arqueo', () => {
  const declarado = {
    efectivo: 9500,
    tarjeta: 5500,
    yape: 0,
    plin: 0,
    transferencia: 0,
    tarjeta_regalo: 0,
  };

  it('el esperado suma fondo, movimientos y pagos con su propina', () => {
    const esperado = esperadoPorForma(
      5000,
      [pago('efectivo', 6000), pago('efectivo', 500, true), pago('tarjeta', 5000)],
      [
        { tipo: 'egreso', montoCent: 2000 },
        { tipo: 'ingreso', montoCent: 500 },
      ],
    );
    expect(esperado.efectivo).toBe(10000);
    expect(esperado.tarjeta).toBe(5000);
  });

  it('un sobrante no compensa el faltante de otra forma', () => {
    const detalle = compararArqueo(
      { ...declarado, efectivo: 10000, tarjeta: 5000, cortesia: 0 },
      declarado,
    );
    expect(faltanteDe(detalle)).toBe(500);
  });

  it('exige declarar todas las formas', () => {
    const { yape: _yape, ...incompleto } = declarado;
    expect(() => compararArqueo({ ...declarado, cortesia: 0 }, incompleto)).toThrow(
      'forma_sin_declarar',
    );
  });
});

describe('reloj', () => {
  const MINUTO = 60_000;
  const ahora = Date.parse('2026-12-31T20:00:00Z');
  const revisar = (desfaseMs: number, horaVista = ahora) =>
    estadoDelReloj({ desfaseMs, horaVista }, ahora, PARAMETROS);

  it('avisa después de 2 minutos y bloquea después de 10', () => {
    expect(revisar(2 * MINUTO)).toBe('bien');
    expect(revisar(2 * MINUTO + 1)).toBe('avisa');
    expect(revisar(-10 * MINUTO)).toBe('avisa');
    expect(revisar(-10 * MINUTO - 1)).toBe('bloquea');
  });

  it('sin red nota que la hora se atrasó', () => {
    expect(revisar(0, ahora + 15 * MINUTO)).toBe('bloquea');
    expect(revisar(0, ahora + 5 * MINUTO)).toBe('avisa');
  });
});
