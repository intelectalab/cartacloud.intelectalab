import { afterEach, expect, it } from 'vitest';
import { enviarACocina } from '../../src/operaciones/cocina';
import { cobrar } from '../../src/operaciones/cobro';
import { agregarProducto } from '../../src/operaciones/cuentas';
import { crearServidor } from '../../src/sincronizacion/api';
import { MotorDeSincronizacion } from '../../src/sincronizacion/motor';
import { CAJERO, MOZO } from '../apoyo/datos';
import { enEfectivo } from '../apoyo/puesto';
import { SalonDePrueba, type EquipoDelSalon } from '../apoyo/salon';
import { ServidorDePrueba } from '../apoyo/servidor';

const salon = new SalonDePrueba();
afterEach(() => salon.local.cerrar());

it('6. mozo y caja sobre la misma mesa sin internet: la venta sube una sola vez', async () => {
  await salon.abrir();
  const internet = new ServidorDePrueba();
  internet.conRed = false;
  const caja = await salon.equipo('caja');
  const mozo = await salon.equipo('mozo');
  const [subeLaCaja, subeElMozo] = [caja, mozo].map(
    ({ puesto }) => new MotorDeSincronizacion(puesto, crearServidor(internet.buscar)),
  ) as [MotorDeSincronizacion, MotorDeSincronizacion];
  const sincronizar = async () => {
    await subeLaCaja.sincronizar();
    await subeElMozo.sincronizar();
  };
  const pedir = ({ puesto }: EquipoDelSalon, usuario: number, productoId: number) =>
    agregarProducto(puesto, usuario, {
      destino: { canal: 'salon', mesaId: 1 },
      productoId,
      modificadores: [],
      nota: '',
      cantidad: 1,
    });

  await sincronizar();
  expect([subeLaCaja.estado.enLinea, subeElMozo.estado.enLinea]).toEqual([false, false]);

  await pedir(mozo, MOZO, 4);
  const delMozo = await pedir(mozo, MOZO, 2);
  await enviarACocina(mozo.puesto, MOZO, {
    cuentaId: delMozo.id,
    lineaIds: delMozo.lineas.map(({ id }) => id),
  });
  expect(salon.local.parrilla.papel).toContain('Pan artesanal');
  await caja.enlace.atender(0);
  expect((await caja.puesto.base.get('cuentas', delMozo.id))?.lineas).toMatchObject([
    { nombre: 'Pan artesanal', tanda: 1, agregadoPor: MOZO },
    { nombre: 'Chicha morada', tanda: 1, agregadoPor: MOZO },
  ]);

  const completa = await pedir(caja, CAJERO, 2);
  expect(completa.id).toBe(delMozo.id);
  await cobrar(caja.puesto, CAJERO, {
    cuentaId: completa.id,
    bolsas: 0,
    partes: [enEfectivo(2100)],
  });
  await caja.enlace.cerrarLoCobrado();
  await mozo.enlace.atender(0);
  expect(await mozo.puesto.base.getAllFromIndex('cuentas', 'estado', 'abierta')).toEqual([]);
  await sincronizar();
  expect(internet.recibidas).toEqual([]);

  internet.conRed = true;
  internet.perderRespuesta = true;
  await sincronizar();
  await sincronizar();
  await sincronizar();
  expect(internet.recibidas.map(({ tipo }) => tipo)).toEqual([
    'turno.abrir',
    'venta.registrar',
    'comprobante.emitir',
  ]);
  expect(internet.numeros()).toEqual(['B001-1']);
  expect(internet.aplicadas('venta.registrar')[0]?.datos).toMatchObject({
    venta_id: delMozo.id,
    mesa_id: 1,
    mozo_id: MOZO,
    totales: { total_cent: 2100 },
  });
  for (const { puesto } of [caja, mozo]) {
    expect(await puesto.base.count('cola')).toBe(0);
    expect(await puesto.base.count('rechazos')).toBe(0);
  }
});
