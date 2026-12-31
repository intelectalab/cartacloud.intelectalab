import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { leerAjuste } from '../../src/datos/base';
import type { Cuenta } from '../../src/datos/tipos';
import { totalesDe } from '../../src/dominio/totales';
import {
  anularEnviado,
  enviarACocina,
  soltarCobro,
  tomarParaCobro,
} from '../../src/operaciones/cocina';
import { cobrar } from '../../src/operaciones/cobro';
import { ponerCortesia } from '../../src/operaciones/cortesias';
import {
  agregarProducto,
  cambiarCantidad,
  descontar,
  dividirPorItem,
  quitarLinea,
  transferir,
  unir,
} from '../../src/operaciones/cuentas';
import { revisarCierre } from '../../src/operaciones/turno';
import { COMBO, conCombo } from '../apoyo/combo';
import { CAJERO, MOZO } from '../apoyo/datos';
import { enEfectivo, falla, type PuestoDePrueba } from '../apoyo/puesto';
import { permiso, SalonDePrueba, type EquipoDelSalon } from '../apoyo/salon';

let salon: SalonDePrueba;
let caja: EquipoDelSalon;
let mozo: EquipoDelSalon;

beforeEach(async () => {
  salon = await new SalonDePrueba().abrir();
  caja = await salon.equipo('caja');
  mozo = await salon.equipo('mozo');
});
afterEach(() => salon.local.cerrar());

const enMesa = (
  puesto: PuestoDePrueba,
  { mesaId = 1, productoId = 2, cantidad = 1, usuario = MOZO } = {},
) =>
  agregarProducto(puesto, usuario, {
    destino: { canal: 'salon', mesaId },
    productoId,
    modificadores: [],
    nota: '',
    cantidad,
  });
const vista = ({ puesto }: EquipoDelSalon, id: string) => puesto.base.get('cuentas', id);
const enviarTodo = (cuenta: Cuenta) =>
  enviarACocina(mozo.puesto, MOZO, {
    cuentaId: cuenta.id,
    lineaIds: cuenta.lineas.map(({ id }) => id),
  });
const cola = async ({ puesto }: EquipoDelSalon) => puesto.base.getAll('cola');

describe('la misma mesa en dos equipos', () => {
  it('lo que agrega el mozo aparece en la caja y al revés', async () => {
    const { id } = await enMesa(mozo.puesto);
    await caja.enlace.atender(0);
    expect((await vista(caja, id))?.lineas).toMatchObject([{ nombre: 'Chicha morada' }]);
    await enMesa(caja.puesto, { productoId: 4, usuario: CAJERO });
    await mozo.enlace.atender(0);
    expect((await vista(mozo, id))?.lineas.map(({ nombre }) => nombre)).toEqual([
      'Chicha morada',
      'Pan artesanal',
    ]);
  });

  it('repetir un plato sin enviar suma en la misma línea, aunque otro la haya cambiado', async () => {
    const { id } = await enMesa(mozo.puesto);
    await enMesa(caja.puesto, { usuario: CAJERO });
    const cuenta = await enMesa(mozo.puesto);
    expect(cuenta.id).toBe(id);
    expect(cuenta.lineas.reduce((suma, linea) => suma + linea.cantidadMil, 0)).toBe(3000);
  });

  it('dos pedidos de equipos distintos nunca repiten número', async () => {
    const nuevo = ({ puesto }: EquipoDelSalon, usuario: number) =>
      agregarProducto(puesto, usuario, {
        destino: { canal: 'para_llevar' },
        productoId: 2,
        modificadores: [],
        nota: '',
        cantidad: 1,
      });
    const primero = await nuevo(mozo, MOZO);
    const segundo = await nuevo(caja, CAJERO);
    await salon.local.nodo.detener();
    await caja.enlace.atender(0);
    const tercero = await nuevo(caja, CAJERO);
    expect([primero, segundo, tercero].map(({ numeroPedido }) => numeroPedido)).toEqual([
      1, 2, 1001,
    ]);
  });

  it('divide, une y cambia de mesa', async () => {
    const cuenta = await enMesa(mozo.puesto, { cantidad: 3 });
    const [queda, sale] = await dividirPorItem(mozo.puesto, MOZO, {
      cuentaId: cuenta.id,
      lineas: [{ lineaId: cuenta.lineas[0]?.id ?? '', cantidad: 1 }],
    });
    expect([queda, sale].map(({ lineas }) => lineas[0]?.cantidadMil)).toEqual([2000, 1000]);
    expect((await transferir(mozo.puesto, MOZO, { cuentaId: sale.id, mesaId: 2 })).mesaId).toBe(2);
    const unida = await unir(mozo.puesto, MOZO, [queda.id, sale.id]);
    expect(unida).toMatchObject({ id: queda.id, mesasUnidas: [2] });
    await mozo.enlace.atender(0);
    expect(await vista(mozo, sale.id)).toBeUndefined();
  });

  it('un descuento y una cortesía parcial se ven igual en los dos equipos', async () => {
    const cuenta = await enMesa(mozo.puesto, { cantidad: 3 });
    const cual = { cuentaId: cuenta.id, lineaId: cuenta.lineas[0]?.id ?? '' };
    await ponerCortesia(mozo.puesto, MOZO, {
      ...cual,
      cantidad: 1,
      causa: 'Demora',
      autorizacion: permiso('cortesia.aplicar', cuenta.id),
    });
    await descontar(mozo.puesto, MOZO, { cuentaId: cuenta.id, tipo: 'porcentaje', valor: 1000 });
    await caja.enlace.atender(0);
    const enCaja = await vista(caja, cuenta.id);
    expect(
      enCaja?.lineas.map(({ cantidadMil, cortesia }) => [cantidadMil, cortesia?.causa]),
    ).toEqual([
      [2000, undefined],
      [1000, 'Demora'],
    ]);
    expect(totalesDe(enCaja as Cuenta).consumoCent).toBe(1440);
    expect(await falla(cambiarCantidad(mozo.puesto, MOZO, { ...cual, cantidad: 5 }))).toBe(
      'quitar_cortesia',
    );
    const parte = enCaja?.lineas[1]?.id ?? '';
    const sinCortesia = await ponerCortesia(mozo.puesto, MOZO, {
      cuentaId: cuenta.id,
      lineaId: parte,
      cantidad: 1,
      causa: null,
    });
    expect(sinCortesia.lineas).toMatchObject([{ cantidadMil: 3000, cortesia: null }]);
  });
});

describe('combos en el local', () => {
  it('cada plato llega a su área y la caja recibe el combo entero', async () => {
    for (const equipo of [caja, mozo]) await conCombo(equipo.puesto);
    const cuenta = await agregarProducto(mozo.puesto, MOZO, {
      destino: { canal: 'salon', mesaId: 1 },
      productoId: COMBO,
      modificadores: [],
      nota: '',
      cantidad: 2,
      componentes: [
        { componenteId: 1, productoId: 1, modificadores: [2] },
        { componenteId: 2, productoId: 2, modificadores: [] },
      ],
    });
    await enviarTodo(cuenta);
    expect(salon.local.parrilla.papel).toContain('Lomo saltado');
    expect(salon.local.parrilla.papel).toContain('Con huevo');
    expect(salon.local.parrilla.papel).not.toContain('Chicha');
    await mozo.enlace.atender(0);
    expect(
      mozo.enlace.estado.comandas.flatMap(({ items }) => items.map(({ texto }) => texto)),
    ).toContain('Chicha morada');
    await caja.enlace.atender(0);
    const enCaja = await vista(caja, cuenta.id);
    expect(enCaja?.lineas).toMatchObject([
      { cantidadMil: 2000, componentes: [{ productoId: 1 }, { productoId: 2 }] },
    ]);
    expect(enCaja && totalesDe(enCaja).consumoCent).toBe((3900 + 300) * 2);
  });
});

describe('cocina', () => {
  it('envía por tandas: la segunda llega como añadido y lo enviado ya no se cambia', async () => {
    const cuenta = await enMesa(mozo.puesto, { productoId: 4 });
    const enviada = await enviarTodo(cuenta);
    expect(enviada.lineas[0]).toMatchObject({ tanda: 1 });
    expect(enviada.lineas[0]?.enviadoCocinaEn).not.toBeNull();
    expect(salon.local.parrilla.papel).toContain('Pan artesanal');
    const cual = { cuentaId: cuenta.id, lineaId: cuenta.lineas[0]?.id ?? '' };
    expect(await falla(cambiarCantidad(mozo.puesto, MOZO, { ...cual, cantidad: 3 }))).toBe(
      'plato_enviado',
    );
    expect(await falla(quitarLinea(mozo.puesto, MOZO, cual))).toBe('plato_enviado');
    expect(await falla(enviarTodo(enviada))).toBe('nada_por_enviar');
    await enviarTodo(await enMesa(mozo.puesto, { productoId: 4 }));
    expect(salon.local.parrilla.papel.toUpperCase()).toContain('ADIDO');
  });

  it('una impresión que falla queda a la vista y se reintenta', async () => {
    await salon.local.parrilla.apagar();
    const enviada = await enviarTodo(await enMesa(mozo.puesto, { productoId: 4 }));
    expect(enviada.lineas[0]).toMatchObject({ tanda: 1, enviadoCocinaEn: null });
    const [trabajo] = mozo.enlace.estado.trabajos;
    expect(trabajo).toMatchObject({ estado: 'error', impresora: 'Parrilla' });
    await salon.local.parrilla.encender();
    await mozo.enlace.reintentar(MOZO, trabajo?.trabajoId ?? '', {});
    expect(mozo.enlace.estado.trabajos).toEqual([]);
    await mozo.enlace.atender(0);
    expect((await vista(mozo, enviada.id))?.lineas[0]?.enviadoCocinaEn).not.toBeNull();
  });

  it('al marcar listo, el mozo se entera', async () => {
    const cocina = await salon.equipo('cocina');
    await enviarTodo(await enMesa(mozo.puesto));
    await cocina.enlace.atender(0);
    const [comanda] = cocina.enlace.estado.comandas;
    expect(comanda).toMatchObject({ estado: 'recibido', mesaTexto: 'Mesa 1', mozoId: MOZO });
    await cocina.enlace.avanzarComanda(CAJERO, comanda?.comandaId ?? '', 'en_preparacion');
    await cocina.enlace.avanzarComanda(CAJERO, comanda?.comandaId ?? '', 'listo');
    await mozo.enlace.atender(0);
    expect(mozo.enlace.estado.comandas).toMatchObject([{ estado: 'listo', mozoId: MOZO }]);
    await mozo.enlace.avanzarComanda(MOZO, comanda?.comandaId ?? '', 'entregado');
    expect(mozo.enlace.estado.comandas).toEqual([]);
  });
});

describe('cobro de una mesa compartida', () => {
  it('lo anulado después de enviar sube con su permiso, detrás de la venta', async () => {
    const cuenta = await enviarTodo(await enMesa(mozo.puesto, { productoId: 4 }));
    const lineaId = cuenta.lineas[0]?.id ?? '';
    await enMesa(mozo.puesto);
    await anularEnviado(mozo.puesto, MOZO, {
      cuentaId: cuenta.id,
      lineaId,
      cantidad: 1,
      causa: 'demora',
      causaTexto: '',
      yaPreparado: true,
      autorizacion: permiso('item.anular_enviado', lineaId),
    });
    await caja.enlace.atender(0);
    await cobrar(caja.puesto, CAJERO, {
      cuentaId: cuenta.id,
      bolsas: 0,
      partes: [enEfectivo(800)],
    });
    const subidas = (await cola(caja)).slice(1);
    expect(subidas.map(({ tipo }) => tipo)).toEqual([
      'autorizacion.registrar',
      'venta.registrar',
      'item.anular',
      'comprobante.emitir',
    ]);
    expect(subidas[1]?.datos['lineas']).toMatchObject([
      { nombre: 'Chicha morada' },
      { id: lineaId, nombre: 'Pan artesanal', anuladoEn: '2026-12-31T18:00:00.000Z' },
    ]);
    expect(subidas[2]).toMatchObject({
      usuarioId: MOZO,
      dependeDe: [subidas[1]?.operacionUuid],
      datos: { lineaId, cantidadMil: 1000, causa: 'demora', yaPreparado: true },
    });
  });

  it('mientras la caja cobra, el mozo no puede cambiarla; al soltarla sí', async () => {
    const { id } = await enMesa(mozo.puesto);
    await caja.enlace.atender(0);
    await tomarParaCobro(caja.puesto, CAJERO, id);
    expect(await falla(enMesa(mozo.puesto))).toBe('cuenta_en_cobro');
    expect((await vista(mozo, id))?.nodo?.enCobro).toMatchObject({ nombre: 'caja 1' });
    await soltarCobro(caja.puesto, CAJERO, id);
    expect((await enMesa(mozo.puesto)).lineas[0]?.cantidadMil).toBe(2000);
  });

  it('el equipo de un mozo no cobra', async () => {
    const { id } = await enMesa(mozo.puesto);
    const pago = { cuentaId: id, bolsas: 0, partes: [enEfectivo(800)] };
    expect(await falla(cobrar(mozo.puesto, CAJERO, pago))).toBe('solo_en_caja');
  });

  it('con el nodo caído cobra lo que ya veía y lo cierra al volver', async () => {
    const { id } = await enMesa(mozo.puesto);
    await caja.enlace.atender(0);
    await salon.local.nodo.detener();
    await caja.enlace.atender(0);
    expect(caja.enlace.estado.conexion).toBe('caido');
    expect(await falla(enMesa(caja.puesto, { usuario: CAJERO }))).toBe('nodo_caido');
    expect(await falla(enMesa(caja.puesto, { mesaId: 2, usuario: CAJERO }))).toBe('nodo_caido');
    await cobrar(caja.puesto, CAJERO, { cuentaId: id, bolsas: 0, partes: [enEfectivo(800)] });
    expect(await leerAjuste(caja.puesto.base, 'cierresEnElNodo')).toHaveLength(1);
    await salon.local.encender();
    await caja.enlace.usar(salon.local.url);
    expect(await leerAjuste(caja.puesto.base, 'cierresEnElNodo')).toEqual([]);
    expect(await vista(caja, id)).toMatchObject({ estado: 'cobrada' });
    await mozo.enlace.usar(salon.local.url);
    expect(await vista(mozo, id)).toBeUndefined();
    expect(await caja.puesto.base.count('rechazos')).toBe(0);
  });

  it('si agregaron algo mientras la caja cobraba desconectada, lo dice', async () => {
    const { id } = await enMesa(mozo.puesto);
    await caja.enlace.atender(0);
    const { puesto } = caja;
    delete puesto.nodo;
    await enMesa(mozo.puesto, { productoId: 4 });
    await cobrar(puesto, CAJERO, { cuentaId: id, bolsas: 0, partes: [enEfectivo(800)] });
    await caja.enlace.conectar();
    expect(await puesto.base.getAll('rechazos')).toMatchObject([
      {
        detalle: 'En la mesa 1 se agregó después del cobro: 1 Pan artesanal. Cóbralo aparte.',
      },
    ]);
  });

  it('las mesas de otra caja no impiden cerrar el turno', async () => {
    const otra = await salon.equipo('caja', 2);
    await enMesa(mozo.puesto);
    await caja.enlace.atender(0);
    await otra.enlace.atender(0);
    expect((await revisarCierre(caja.puesto, false)).impedimentos).toEqual(['ventas_por_cobrar']);
    await transferirAmbiente(otra.puesto);
    expect((await revisarCierre(otra.puesto, false)).impedimentos).toEqual([]);
  });
});

async function transferirAmbiente({ base }: PuestoDePrueba): Promise<void> {
  const fila = await base.get('maestros', ['ambiente', '1']);
  if (fila) await base.put('maestros', { ...fila, datos: { ...fila.datos, cajaId: 1 } });
}
