import { beforeEach, describe, expect, it } from 'vitest';
import { abrirBase, enTransaccion } from '../src/datos/base';
import type { Maestros, Promocion } from '../src/datos/tipos';
import { ofertasDe } from '../src/dominio/promociones';
import { totalesDe } from '../src/dominio/totales';
import { anularVenta } from '../src/operaciones/anulacion';
import { cobrar } from '../src/operaciones/cobro';
import { agregarProducto, descontar } from '../src/operaciones/cuentas';
import { ponerCupon } from '../src/operaciones/cupones';
import { consultarTarjeta, venderTarjeta } from '../src/operaciones/tarjetas';
import { crearServidor, FallaDelServidor } from '../src/sincronizacion/api';
import { operacionParaEnviar } from '../src/sincronizacion/traductor';
import { COMBO, conCombo } from './apoyo/combo';
import { CAJERO, SUPERVISOR } from './apoyo/datos';
import { conTurno, enEfectivo, falla, type PuestoDePrueba } from './apoyo/puesto';

const REGLA = {
  porcentajeBp: null,
  montoCent: null,
  lleva: null,
  paga: null,
  precioCent: null,
  topeCent: null,
  minimoCent: null,
  productoIds: [],
  categoriaIds: [],
  canales: [],
  dias: [],
  horaDesde: null,
  horaHasta: null,
};
const promocion = (cambios: Partial<Promocion>): Promocion => ({
  id: 1,
  nombre: 'Chicha 2x1',
  tipo: 'nxm',
  regla: { ...REGLA, lleva: 2, paga: 1, productoIds: [2] },
  requiereCupon: false,
  usosPorCliente: null,
  desde: '2026-12-01T05:00:00.000Z',
  hasta: null,
  disponibles: null,
  ...cambios,
});

let puesto: PuestoDePrueba;
const poner = <E extends keyof Maestros>(entidad: E, ...filas: Maestros[E][]) =>
  enTransaccion(puesto.base, async (escritura) => {
    for (const [i, datos] of filas.entries()) {
      const clave = 'id' in datos ? String(datos.id) : `prueba-${String(i)}`;
      await escritura.objectStore('maestros').put({ entidad, clave, datos });
    }
  });
const pedir = (productoId: number, cantidad = 1, extra = {}) =>
  agregarProducto(puesto, CAJERO, {
    destino: { canal: 'salon', mesaId: 1 },
    productoId,
    modificadores: [],
    nota: '',
    cantidad,
    ...extra,
  });
const subida = async (tipo: string) => {
  const operacion = (await puesto.base.getAll('cola')).find((una) => una.tipo === tipo);
  return (operacion ? operacionParaEnviar(operacion) : null) as {
    operacion_uuid: string;
    depende_de: string[];
    datos: Record<string, never>;
  } | null;
};

beforeEach(async () => {
  puesto = await conTurno();
});

describe('combos', () => {
  beforeEach(() => conCombo(puesto));
  const lomo = { componenteId: 1, productoId: 1, modificadores: [2] };

  it('suma el recargo del sustituto y las opciones de cada plato, en una sola línea', async () => {
    const cuenta = await pedir(COMBO, 2, {
      componentes: [lomo, { componenteId: 2, productoId: 4, modificadores: [] }],
    });
    expect(totalesDe(cuenta).consumoCent).toBe((3900 + 300 + 200) * 2);
    await cobrar(puesto, CAJERO, {
      cuentaId: cuenta.id,
      bolsas: 0,
      partes: [enEfectivo(8800)],
    });
    const venta = await subida('venta.registrar');
    const [linea] = venta?.datos['lineas'] as unknown as [Record<string, never>];
    const componentes = linea['componentes'] as unknown as { id: string; producto_id: number }[];
    expect(linea).toMatchObject({ precio_unit_cent: 4400, total_cent: 8800 });
    expect(componentes).toMatchObject([
      { componente_id: 1, producto_id: 1, cantidad_mil: 1000, recargo_cent: 0 },
      { componente_id: 2, producto_id: 4, cantidad_mil: 2000, recargo_cent: 200 },
    ]);
    expect(linea['modificadores']).toMatchObject([
      { modificador_id: 2, linea_componente_id: componentes[0]?.id },
    ]);
    expect((await subida('comprobante.emitir'))?.datos['detalle']).toMatchObject([
      { descripcion: 'Combo criollo' },
    ]);
  });

  it('no acepta un plato que no es del combo, uno agotado ni opciones incompletas', async () => {
    const con = (productoId: number) =>
      falla(
        pedir(COMBO, 1, {
          componentes: [lomo, { componenteId: 2, productoId, modificadores: [] }],
        }),
      );
    expect(await con(6)).toBe('opciones_invalidas');
    await poner('agotado', { id: 9, productoId: 4 });
    expect(await con(4)).toBe('producto_agotado');
    expect(await falla(pedir(COMBO))).toBe('opciones_invalidas');
  });

  it('dos combos iguales se juntan y dos distintos no', async () => {
    const chicha = { componenteId: 2, productoId: 2, modificadores: [] };
    const pan = { componenteId: 2, productoId: 4, modificadores: [] };
    await pedir(COMBO, 1, { componentes: [lomo, chicha] });
    await pedir(COMBO, 1, { componentes: [lomo, chicha] });
    const { lineas } = await pedir(COMBO, 1, { componentes: [lomo, pan] });
    expect(lineas.map(({ cantidadMil }) => cantidadMil)).toEqual([2000, 1000]);
  });
});

describe('promociones y cupones', () => {
  it('aplica la promoción vigente y la manda con sus líneas', async () => {
    await poner('promocion', promocion({}));
    const cuenta = await pedir(2, 3);
    const hecho = await cobrar(puesto, CAJERO, {
      cuentaId: cuenta.id,
      bolsas: 0,
      partes: [enEfectivo(1600)],
    });
    expect(hecho.cuenta.totalCent).toBe(1600);
    const venta = await subida('venta.registrar');
    expect(venta?.datos).toMatchObject({
      promociones: [
        {
          promocion_id: 1,
          cupon_id: null,
          nombre: 'Chicha 2x1',
          descuento_cent: 800,
          lineas: [{ linea_id: cuenta.lineas[0]?.id, descuento_cent: 800 }],
        },
      ],
      lineas: [{ descuento_cent: 800, total_cent: 1600 }],
    });
  });

  it('no toca lo que tiene descuento a mano, ni las agotadas, ni las que son por cliente', async () => {
    const cuenta = await pedir(2, 2);
    const consumo = (una: Promocion, cual = cuenta) =>
      totalesDe(cual, ofertasDe([una], [], 'America/Lima')).consumoCent;
    expect(consumo(promocion({}))).toBe(800);
    expect(consumo(promocion({ disponibles: 0 }))).toBe(1600);
    expect(consumo(promocion({ usosPorCliente: 1 }))).toBe(1600);
    expect(consumo(promocion({ requiereCupon: true }))).toBe(1600);
    const conDescuento = await descontar(puesto, CAJERO, {
      cuentaId: cuenta.id,
      tipo: 'porcentaje',
      valor: 1000,
    });
    expect(consumo(promocion({}), conDescuento)).toBe(1440);
  });

  it('el cupón se usa sin red con lo descargado; con red manda el servidor', async () => {
    await poner('promocion', promocion({ requiereCupon: true }));
    await poner('cupon', { id: 5, promocionId: 1, codigo: 'CHICHA', disponibles: 3 });
    const cuenta = await pedir(2, 2);
    const usar = (servidor: ReturnType<typeof crearServidor>, codigo = 'chicha ') =>
      ponerCupon(puesto, servidor, CAJERO, { cuentaId: cuenta.id, codigo });
    const sinRed = crearServidor(() => Promise.reject(new Error('sin red')));
    const conRed = crearServidor(() =>
      Promise.resolve(Response.json({ disponible: false, mensaje: 'Ya no tiene usos.' })),
    );
    expect(await falla(usar(sinRed, 'OTRO'))).toBe('cupon_no_sirve');
    await expect(usar(conRed)).rejects.toBeInstanceOf(FallaDelServidor);
    expect((await usar(sinRed)).cupones).toEqual([
      { cuponId: 5, promocionId: 1, codigo: 'CHICHA' },
    ]);
    const { cuenta: cobrada } = await cobrar(puesto, CAJERO, {
      cuentaId: cuenta.id,
      bolsas: 0,
      partes: [enEfectivo(800)],
    });
    expect(cobrada.totalCent).toBe(800);
    expect((await subida('venta.registrar'))?.datos['promociones']).toMatchObject([
      { cupon_id: 5 },
    ]);
  });
});

describe('tarjetas de regalo', () => {
  const CODIGO = 'REGALO1234';
  const CON_GUIONES = 'regalo-1234 ';
  const sinRed = crearServidor(() => Promise.reject(new Error('sin red')));
  const responde = (datos: unknown, pedidos: RequestInit[] = []) =>
    crearServidor((_ruta, opciones) => {
      pedidos.push(opciones);
      return Promise.resolve(Response.json(datos));
    });
  const conSaldo = responde({ saldo_cent: 1000, vence_en: null, estado: 'vigente' });
  const pagar = (cuentaId: string, montoCent: number) =>
    cobrar(puesto, CAJERO, {
      cuentaId,
      bolsas: 0,
      partes: [
        {
          tipo: '03',
          cliente: null,
          recibidoCent: null,
          pagos: [
            {
              forma: 'tarjeta_regalo',
              montoCent,
              esPropina: false,
              tarjeta: { codigo: CODIGO, sinRed: true },
            },
          ],
        },
      ],
    });

  it('sin red solo vale si se consultó en 24 horas y hasta su saldo', async () => {
    const consultar = (servidor = sinRed) =>
      consultarTarjeta(puesto, servidor, CAJERO, CON_GUIONES);
    expect(await falla(consultar())).toBe('tarjeta_sin_consulta');
    expect(await consultar(conSaldo)).toMatchObject({ saldoCent: 1000, sinRed: false });
    expect(await consultar()).toMatchObject({ saldoCent: 1000, sinRed: true });
    const primera = await pedir(2);
    const { cuenta } = await pagar(primera.id, 800);
    expect(JSON.stringify(cuenta)).not.toContain(CODIGO);
    expect(cuenta.pagos).toMatchObject([{ referencia: '1234' }]);
    expect((await subida('venta.registrar'))?.datos['pagos']).toMatchObject([
      { forma: 'tarjeta_regalo', tarjeta_codigo: CODIGO, tarjeta_sin_red: true },
    ]);
    expect(await consultar()).toMatchObject({ saldoCent: 200 });
    const segunda = await pedir(2);
    expect(await falla(pagar(segunda.id, 800))).toBe('tarjeta_sin_saldo');
    puesto.avanzar(86_400_000);
    expect(await falla(consultar())).toBe('tarjeta_sin_consulta');
  });

  it('se vende con internet y el efectivo entra a la caja', async () => {
    const pedidos: RequestInit[] = [];
    const servidor = responde({ codigo: CODIGO, saldo_cent: 5000, vence_en: null }, pedidos);
    const venta = { montoCent: 5000, clave: 'clave-de-la-venta' };
    expect(await falla(venderTarjeta(puesto, sinRed, CAJERO, venta))).toBe('necesita_internet');
    expect(await puesto.base.count('movimientos')).toBe(0);
    expect((await venderTarjeta(puesto, servidor, CAJERO, venta)).codigo).toBe(CODIGO);
    expect(pedidos[0]?.headers).toMatchObject({
      'Idempotency-Key': 'clave-de-la-venta',
      'X-Usuario-Id': '1',
    });
    expect(await puesto.base.getAll('movimientos')).toMatchObject([
      { tipo: 'ingreso', montoCent: 5000, causa: 'Tarjeta de regalo 1234' },
    ]);
  });
});

describe('nota de crédito al anular', () => {
  const anular = (cuentaId: string) =>
    anularVenta(puesto, CAJERO, {
      cuentaId,
      motivo: 'Se cobró dos veces',
      autorizacion: {
        id: crypto.randomUUID(),
        capacidad: 'comprobante.anular',
        solicitadoPor: CAJERO,
        autorizadoPor: SUPERVISOR,
        objetoTipo: 'venta',
        objetoId: cuentaId,
        ocurridoEn: '2026-12-31T18:00:00.000Z',
      },
    });
  const vender = async () => {
    const cuenta = await pedir(2);
    await cobrar(puesto, CAJERO, { cuentaId: cuenta.id, bolsas: 0, partes: [enEfectivo(800)] });
    return cuenta.id;
  };

  it('sale con la serie de su tipo, su propio número y después de la anulación', async () => {
    for (const [serie, modificaTipo] of [
      ['BC01', '03'],
      ['FC01', '01'],
    ] as const) {
      await puesto.base.put('series', {
        tipo: '07',
        serie,
        modificaTipo,
        ultimoCorrelativo: 4,
        estado: 'activa',
        ultimaEmision: null,
      });
    }
    await anular(await vender());
    const nota = await subida('nota_credito.emitir');
    const comprobante = await subida('comprobante.emitir');
    expect(nota?.datos).toMatchObject({
      serie: 'BC01',
      correlativo: 5,
      comprobante_id: comprobante?.datos['comprobante_id'],
      motivo_codigo: '01',
      motivo: 'Se cobró dos veces',
      importe_total_cent: 800,
    });
    expect(nota?.depende_de).toEqual([
      (await subida('venta.anular'))?.operacion_uuid,
      comprobante?.operacion_uuid,
    ]);
    expect(await puesto.base.get('series', ['07', 'FC01'])).toMatchObject({ ultimoCorrelativo: 4 });
  });

  it('sin serie de notas la venta se anula igual', async () => {
    await anular(await vender());
    expect(await subida('nota_credito.emitir')).toBeNull();
  });
});

it('un equipo con la versión anterior conserva sus cuentas y vuelve a bajar los datos', async () => {
  const nombre = `anterior-${crypto.randomUUID()}`;
  await new Promise<void>((listo, mal) => {
    const pedido = indexedDB.open(nombre, 2);
    pedido.onerror = () => {
      mal(new Error('no abrió'));
    };
    pedido.onupgradeneeded = () => {
      const cuentas = pedido.result.createObjectStore('cuentas', { keyPath: 'id' });
      cuentas.put({ id: 'a', estado: 'abierta', lineas: [{ id: 'l', cantidadMil: 1000 }] });
      pedido.result.createObjectStore('ajustes').put('vieja', 'marca');
    };
    pedido.onsuccess = () => {
      pedido.result.close();
      listo();
    };
  });
  const base = await abrirBase(nombre);
  expect(await base.get('ajustes', 'marca')).toBeUndefined();
  expect(await base.get('cuentas', 'a')).toMatchObject({
    nodo: null,
    anuladas: [],
    cupones: [],
    lineas: [{ cantidadMil: 1000, tanda: null, componentes: [], autorizaciones: [] }],
  });
});
