import { describe, expect, it } from 'vitest';
import { enTransaccion } from '../src/datos/base';
import { cobrar } from '../src/operaciones/cobro';
import { agregarProducto, descontar } from '../src/operaciones/cuentas';
import { CAJERO } from './apoyo/datos';
import { conTurno, enEfectivo, falla, pedir, TARDE, vender } from './apoyo/puesto';

const MINUTO = 60_000;

describe('numeración', () => {
  it('cada comprobante toma el número siguiente de su serie', async () => {
    const puesto = await conTurno();
    const numeros = [];
    for (let i = 0; i < 3; i++) {
      const { comprobantes } = await vender(puesto);
      numeros.push(comprobantes.map(({ serie, correlativo }) => `${serie}-${String(correlativo)}`));
    }
    expect(numeros.flat()).toEqual(['B001-1', 'B001-2', 'B001-3']);
  });

  it('dos cobros a la vez no toman el mismo número', async () => {
    const puesto = await conTurno();
    const cuentas = await Promise.all([1, 2, 3].map((mesa) => pedir(puesto, 2, mesa)));
    const cobros = await Promise.all(
      cuentas.map(({ id }) =>
        cobrar(puesto, CAJERO, { cuentaId: id, bolsas: 0, partes: [enEfectivo(800)] }),
      ),
    );
    const numeros = cobros.flatMap(({ comprobantes }) => comprobantes.map((c) => c.correlativo));
    expect(numeros.sort()).toEqual([1, 2, 3]);
  });

  it('la misma cuenta no se cobra dos veces', async () => {
    const puesto = await conTurno();
    const { id } = await pedir(puesto);
    const intento = () =>
      cobrar(puesto, CAJERO, { cuentaId: id, bolsas: 0, partes: [enEfectivo(800)] });
    const resultados = await Promise.allSettled([intento(), intento()]);
    expect(resultados.map(({ status }) => status).sort()).toEqual(['fulfilled', 'rejected']);
    expect(await puesto.base.count('comprobantes')).toBe(1);
  });

  it('si el cobro no se guarda, ni el número ni la cola avanzan', async () => {
    const puesto = await conTurno();
    const { id } = await pedir(puesto);
    const antes = await puesto.base.count('cola');
    expect(
      await falla(cobrar(puesto, CAJERO, { cuentaId: id, bolsas: 0, partes: [enEfectivo(700)] })),
    ).toBe('pagos_no_cuadran');
    expect(await puesto.base.count('cola')).toBe(antes);
    expect((await puesto.base.get('series', ['03', 'B001']))?.ultimoCorrelativo).toBe(0);
    expect((await vender(puesto)).comprobantes[0]?.correlativo).toBe(1);
  });

  it('una serie congelada no emite', async () => {
    const puesto = await conTurno();
    const { id } = await pedir(puesto);
    await enTransaccion(puesto.base, async (escritura) => {
      const serie = await escritura.objectStore('series').get(['03', 'B001']);
      if (serie) await escritura.objectStore('series').put({ ...serie, estado: 'congelada' });
    });
    expect(
      await falla(cobrar(puesto, CAJERO, { cuentaId: id, bolsas: 0, partes: [enEfectivo(800)] })),
    ).toBe('sin_serie');
  });
});

describe('reloj', () => {
  it('con la hora 15 minutos atrás no emite, aunque no haya red', async () => {
    const puesto = await conTurno();
    await vender(puesto);
    const { id } = await pedir(puesto);
    puesto.avanzar(-15 * MINUTO);
    expect(
      await falla(cobrar(puesto, CAJERO, { cuentaId: id, bolsas: 0, partes: [enEfectivo(800)] })),
    ).toBe('reloj_desfasado');
    expect(await puesto.base.count('comprobantes')).toBe(1);
  });

  it('un segundo antes del último comprobante de la serie ya no emite', async () => {
    const puesto = await conTurno();
    await vender(puesto);
    const { id } = await pedir(puesto);
    puesto.avanzar(-1000);
    expect(
      await falla(cobrar(puesto, CAJERO, { cuentaId: id, bolsas: 0, partes: [enEfectivo(800)] })),
    ).toBe('reloj_retrocede');
  });

  it('las cuentas siguen aunque el reloj esté mal', async () => {
    const puesto = await conTurno();
    await vender(puesto);
    puesto.avanzar(-60 * MINUTO);
    expect((await pedir(puesto)).lineas).toHaveLength(1);
  });
});

describe('cobro', () => {
  it('guarda la venta tal como se emitió', async () => {
    const puesto = await conTurno();
    const { id } = await agregarProducto(puesto, CAJERO, {
      destino: { canal: 'salon', mesaId: 1 },
      productoId: 1,
      modificadores: [2],
      nota: 'sin cebolla',
      cantidad: 2,
    });
    const { cuenta, comprobantes, vueltoCent } = await cobrar(puesto, CAJERO, {
      cuentaId: id,
      bolsas: 0,
      partes: [
        {
          tipo: '01',
          cliente: { tipoDoc: '6', numDoc: '20123456786', nombre: 'Puerto SAC' },
          pagos: [
            { forma: 'yape', montoCent: 5000, esPropina: false },
            { forma: 'efectivo', montoCent: 2000, esPropina: false },
            { forma: 'efectivo', montoCent: 500, esPropina: true },
          ],
          recibidoCent: 5000,
        },
      ],
    });
    expect(vueltoCent).toBe(2500);
    expect(cuenta).toMatchObject({ estado: 'cobrada', totalCent: 7000 });
    expect(comprobantes[0]).toMatchObject({
      serie: 'F001',
      importeTotalCent: 7000,
      totalGravadoCent: 6335,
      totalIgvCent: 665,
      regimenIgv: 'restaurante_mype',
      emitidoEn: new Date(TARDE).toISOString(),
    });
    const cola = await puesto.base.getAll('cola');
    expect(cola.map(({ tipo }) => tipo)).toEqual([
      'turno.abrir',
      'venta.registrar',
      'comprobante.emitir',
    ]);
    expect(cola[2]?.dependeDe).toEqual([cola[1]?.operacionUuid]);
    expect(cola[1]?.datos).toMatchObject({
      ventaId: id,
      totales: { consumoCent: 7000, propinaCent: 500, totalCent: 7000 },
    });
  });

  it('la venta del 31 y la del 1 llevan cada una su tasa', async () => {
    const puesto = await conTurno(1, Date.parse('2027-01-01T04:50:00Z'));
    const antes = await vender(puesto);
    puesto.avanzar(20 * MINUTO);
    const despues = await vender(puesto);
    expect(antes.comprobantes[0]?.lineas[0]?.tasaBp).toBe(1050);
    expect(despues.comprobantes[0]?.lineas[0]?.tasaBp).toBe(1500);
    expect(despues.cuenta.diaOperativo).toBe('2026-12-31');
  });

  it('sin tasa vigente no cobra', async () => {
    const puesto = await conTurno(1, Date.parse('2028-02-01T18:00:00Z'));
    expect(await falla(vender(puesto))).toBe('sin_tasa');
  });

  it('dividir por monto da un comprobante por parte y el residuo va al último', async () => {
    const puesto = await conTurno();
    const { id } = await pedir(puesto);
    const { comprobantes } = await cobrar(puesto, CAJERO, {
      cuentaId: id,
      bolsas: 0,
      partes: [enEfectivo(266), enEfectivo(266), enEfectivo(268)],
    });
    expect(comprobantes.map((c) => [c.correlativo, c.importeTotalCent])).toEqual([
      [1, 266],
      [2, 266],
      [3, 268],
    ]);
    expect(comprobantes[0]?.lineas.map(({ descripcion }) => descripcion)).toEqual(['Consumo']);
  });

  it('no divide por monto si hay productos con distinto impuesto', async () => {
    const puesto = await conTurno();
    await pedir(puesto, 2);
    const { id } = await pedir(puesto, 4);
    expect(
      await falla(
        cobrar(puesto, CAJERO, {
          cuentaId: id,
          bolsas: 0,
          partes: [enEfectivo(650), enEfectivo(650)],
        }),
      ),
    ).toBe('afectaciones_mixtas');
  });

  it('las bolsas suman aparte del consumo', async () => {
    const puesto = await conTurno();
    const { id } = await pedir(puesto);
    const { comprobantes } = await cobrar(puesto, CAJERO, {
      cuentaId: id,
      bolsas: 2,
      partes: [enEfectivo(900)],
    });
    expect(comprobantes[0]).toMatchObject({ totalIcbperCent: 100, importeTotalCent: 900 });
  });

  it('el recargo al consumo se reparte y el total cuadra', async () => {
    const puesto = await conTurno();
    await enTransaccion(puesto.base, async (escritura) => {
      const local = await escritura.objectStore('maestros').get(['local', '1']);
      if (local) {
        await escritura
          .objectStore('maestros')
          .put({ ...local, datos: { ...local.datos, recargoConsumoBp: 1000 } });
      }
    });
    const { id } = await pedir(puesto);
    const { comprobantes, cuenta } = await cobrar(puesto, CAJERO, {
      cuentaId: id,
      bolsas: 0,
      partes: [enEfectivo(436), enEfectivo(436)],
    });
    expect(cuenta.totalCent).toBe(872);
    expect(comprobantes.map((c) => c.totalRecargoCent)).toEqual([36, 36]);
  });

  it.each([
    ['falta_cliente', { tipo: '01' as const, cliente: null }],
    [
      'documento_invalido',
      {
        tipo: '01' as const,
        cliente: { tipoDoc: '6' as const, numDoc: '20123456780', nombre: 'X' },
      },
    ],
    [
      'documento_invalido',
      { tipo: '03' as const, cliente: { tipoDoc: '1' as const, numDoc: '123', nombre: 'X' } },
    ],
  ])('rechaza con %s', async (codigo, comprobante) => {
    const puesto = await conTurno();
    const { id } = await pedir(puesto);
    expect(
      await falla(
        cobrar(puesto, CAJERO, {
          cuentaId: id,
          bolsas: 0,
          partes: [{ ...enEfectivo(800), ...comprobante }],
        }),
      ),
    ).toBe(codigo);
  });

  it('un descuento que quedó sobre el tope pide autorización antes de cobrar', async () => {
    const puesto = await conTurno();
    await pedir(puesto, 4);
    const { id, lineas } = await pedir(puesto, 2);
    await descontar(puesto, CAJERO, { cuentaId: id, tipo: 'monto', valor: 130 });
    const { quitarLinea } = await import('../src/operaciones/cuentas');
    await quitarLinea(puesto, CAJERO, { cuentaId: id, lineaId: lineas[1]?.id ?? '' });
    expect(
      await falla(cobrar(puesto, CAJERO, { cuentaId: id, bolsas: 0, partes: [enEfectivo(370)] })),
    ).toBe('descuento_sobre_tope');
  });
});
