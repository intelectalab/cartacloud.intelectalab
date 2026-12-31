import { afterEach, beforeEach, expect, it } from 'vitest';
import { totalesDe } from '../../src/dominio/totales';
import { montoEnLetras } from '../../src/dominio/letras';
import { cobrar } from '../../src/operaciones/cobro';
import { agregarProducto } from '../../src/operaciones/cuentas';
import {
  abrirCajon,
  imprimirComprobantes,
  imprimirPrecuenta,
} from '../../src/operaciones/impresion';
import { CAJERO, MOZO } from '../apoyo/datos';
import { enEfectivo, falla } from '../apoyo/puesto';
import { permiso, SalonDePrueba, type EquipoDelSalon } from '../apoyo/salon';

let salon: SalonDePrueba;
let caja: EquipoDelSalon;

beforeEach(async () => {
  salon = await new SalonDePrueba().abrir();
  caja = await salon.equipo('caja');
});
afterEach(() => salon.local.cerrar());

const pedir = () =>
  agregarProducto(caja.puesto, CAJERO, {
    destino: { canal: 'salon', mesaId: 1 },
    productoId: 2,
    modificadores: [],
    nota: 'sin hielo',
    cantidad: 2,
  });
const anotaciones = async () =>
  (await caja.puesto.base.getAll('cola'))
    .filter(({ tipo }) => tipo === 'bitacora.local')
    .map(({ datos }) => datos['accion']);

it('imprime la precuenta, marca que pidieron la cuenta y lo anota', async () => {
  const cuenta = await pedir();
  await imprimirPrecuenta(caja.puesto, CAJERO, {
    cuenta,
    totales: totalesDe(cuenta),
    nombre: 'Mesa 1',
    atendio: 'Rosa',
    recargoCent: 0,
  });
  for (const texto of ['Mesa 1', 'Chicha morada', '16.00', 'No es un comprobante']) {
    expect(salon.local.caja.papel).toContain(texto);
  }
  expect((await caja.puesto.base.get('cuentas', cuenta.id))?.porCobrarDesde).not.toBeNull();
  expect(await anotaciones()).toEqual(['pos.imprimir_precuenta']);
});

it('imprime el comprobante después de cobrar y anota solo la reimpresión', async () => {
  const cuenta = await pedir();
  const hecho = await cobrar(caja.puesto, CAJERO, {
    cuentaId: cuenta.id,
    bolsas: 0,
    partes: [enEfectivo(1600)],
  });
  const imprimir = (otraVez: boolean) =>
    imprimirComprobantes(caja.puesto, CAJERO, { ...hecho, formas: () => 'Efectivo', otraVez });
  await imprimir(false);
  for (const texto of ['Boleta de venta', '16.00', 'SON: DIECI', 'Efectivo']) {
    expect(salon.local.caja.papel).toContain(texto);
  }
  expect(await anotaciones()).toEqual([]);
  await imprimir(true);
  expect(await anotaciones()).toEqual(['pos.reimprimir']);
});

it('el cajón sin venta exige permiso o autorización, y queda anotado', async () => {
  const { dispositivoId } = (await caja.puesto.base.get('ajustes', 'equipo')) as never as {
    dispositivoId: string;
  };
  expect(await falla(abrirCajon(caja.puesto, MOZO, { dispositivoId }))).toBe('sin_permiso');
  await abrirCajon(caja.puesto, MOZO, {
    dispositivoId,
    autorizacion: permiso('cajon.abrir_sin_venta', dispositivoId),
  });
  expect(await anotaciones()).toEqual(['pos.abrir_cajon']);
});

it.each([
  [100, 'SON: UNO CON 00/100 SOLES'],
  [2150, 'SON: VEINTIUNO CON 50/100 SOLES'],
  [10_000, 'SON: CIEN CON 00/100 SOLES'],
  [103_105, 'SON: MIL TREINTA Y UNO CON 05/100 SOLES'],
  [2_100_000, 'SON: VEINTIÚN MIL CON 00/100 SOLES'],
  [100_000_000, 'SON: UN MILLÓN CON 00/100 SOLES'],
])('%i céntimos en letras', (cent, texto) => {
  expect(montoEnLetras(cent)).toBe(texto);
});
