import { describe, expect, it } from 'vitest';
import { openDB } from 'idb';
import { abrirBase, enTransaccion } from '../src/datos/base';
import { numeroDePedido } from '../src/dominio/pedidos';
import { cambiarAgotado } from '../src/operaciones/agotados';
import { marcar } from '../src/operaciones/marcacion';
import { leerTodos } from '../src/operaciones/puesto';
import { crearServidor } from '../src/sincronizacion/api';
import { MotorDeSincronizacion } from '../src/sincronizacion/motor';
import { CAJERO, MOZO, PIN } from './apoyo/datos';
import { conTurno, crearPuesto, falla, pedir } from './apoyo/puesto';
import { ServidorDePrueba } from './apoyo/servidor';

const agotadosDe = async (puesto: Parameters<typeof cambiarAgotado>[0]) =>
  (await enTransaccion(puesto.base, (escritura) => leerTodos(escritura, 'agotado'))).map(
    ({ productoId }) => productoId,
  );

describe('agotados desde la caja', () => {
  it('marcar y retirar se guarda, sube y se respeta al pedir', async () => {
    const puesto = await conTurno();
    await cambiarAgotado(puesto, CAJERO, { productoId: 2, agotado: true });
    expect(await falla(pedir(puesto, 2))).toBe('producto_agotado');
    await cambiarAgotado(puesto, CAJERO, { productoId: 3, agotado: false });
    expect((await pedir(puesto, 3)).lineas).toHaveLength(1);
    const cola = await puesto.base.getAll('cola');
    expect(cola.filter(({ tipo }) => tipo === 'agotado.cambiar').map(({ datos }) => datos)).toEqual(
      [
        expect.objectContaining({ productoId: 2, agotado: true }),
        expect.objectContaining({ productoId: 3, agotado: false }),
      ],
    );
  });

  it('repetir el mismo estado no vuelve a subirlo', async () => {
    const puesto = await conTurno();
    await cambiarAgotado(puesto, CAJERO, { productoId: 3, agotado: true });
    expect(await puesto.base.count('cola')).toBe(1);
  });

  it('sin permiso no se puede', async () => {
    const puesto = await conTurno();
    expect(await falla(cambiarAgotado(puesto, MOZO, { productoId: 2, agotado: true }))).toBe(
      'sin_permiso',
    );
  });

  it('una descarga no borra lo que todavía no subió', async () => {
    const servidor = new ServidorDePrueba();
    const puesto = await conTurno();
    await cambiarAgotado(puesto, CAJERO, { productoId: 2, agotado: true });
    await cambiarAgotado(puesto, CAJERO, { productoId: 3, agotado: false });
    servidor.detenerEn = 'agotado.cambiar';
    await new MotorDeSincronizacion(puesto, crearServidor(servidor.buscar)).sincronizar();
    expect(await puesto.base.count('cola')).toBe(2);
    expect(await agotadosDe(puesto)).toEqual([2]);
  });
});

describe('entrada y salida del personal', () => {
  it('cada marca exige el PIN de la persona y queda en la cola', async () => {
    const puesto = await crearPuesto();
    expect(await falla(marcar(puesto, { usuarioId: MOZO, pin: '0000', tipo: 'entrada' }))).toBe(
      'pin_incorrecto',
    );
    expect(await puesto.base.count('cola')).toBe(0);
    await marcar(puesto, { usuarioId: MOZO, pin: PIN, tipo: 'entrada' });
    puesto.avanzar(3_600_000);
    await marcar(puesto, { usuarioId: MOZO, pin: PIN, tipo: 'salida' });
    const cola = await puesto.base.getAll('cola');
    expect(cola.map(({ tipo, usuarioId, datos }) => [tipo, usuarioId, datos['tipo']])).toEqual([
      ['marcacion.registrar', MOZO, 'entrada'],
      ['marcacion.registrar', MOZO, 'salida'],
    ]);
    const ultimas = await enTransaccion(puesto.base, (escritura) =>
      leerTodos(escritura, 'ultima_marca'),
    );
    expect(ultimas).toEqual([
      { id: MOZO, tipo: 'salida', ocurridoEn: new Date(puesto.ahora()).toISOString() },
    ]);
  });

  it('dos toques seguidos no marcan dos veces', async () => {
    const puesto = await crearPuesto();
    await marcar(puesto, { usuarioId: MOZO, pin: PIN, tipo: 'entrada' });
    expect(await falla(marcar(puesto, { usuarioId: MOZO, pin: PIN, tipo: 'entrada' }))).toBe(
      'ya_marcada',
    );
  });

  it('con la hora mal puesta no se marca', async () => {
    const puesto = await crearPuesto();
    await enTransaccion(puesto.base, (escritura) =>
      escritura.objectStore('ajustes').put({ desfaseMs: 15 * 60_000, horaVista: 0 }, 'reloj'),
    );
    expect(await falla(marcar(puesto, { usuarioId: MOZO, pin: PIN, tipo: 'entrada' }))).toBe(
      'reloj_desfasado',
    );
  });
});

describe('número de pedido', () => {
  it('dos cajas del mismo local no repiten ninguno', () => {
    const numeros = [1, 2, 3].flatMap((caja) =>
      Array.from({ length: 2500 }, (_, i) => numeroDePedido(caja, i + 1)),
    );
    expect(new Set(numeros).size).toBe(7500);
    expect([numeroDePedido(1, 1), numeroDePedido(2, 1), numeroDePedido(2, 15)]).toEqual([
      1, 1001, 1015,
    ]);
  });

  it('dos cajas sin red venden a la vez con números distintos', async () => {
    const [una, otra] = [await conTurno(1), await conTurno(2)];
    const pedidos = [];
    for (const puesto of [una, otra, una, otra]) {
      pedidos.push((await pedir(puesto, 2, null)).numeroPedido);
    }
    expect(pedidos).toEqual([1, 1001, 2, 1002]);
  });

  it('un equipo nuevo en la misma caja sigue desde el último que subió', async () => {
    const servidor = new ServidorDePrueba();
    servidor.pedidos = [{ dia_operativo: '2026-12-31', numero: 1007 }];
    const puesto = await conTurno(2);
    servidor.cajaId = 2;
    await new MotorDeSincronizacion(puesto, crearServidor(servidor.buscar)).sincronizar();
    expect((await pedir(puesto, 2, null)).numeroPedido).toBe(1008);
  });
});

describe('actualizar un equipo ya registrado', () => {
  it('la base anterior conserva cuentas, cola y numeración', async () => {
    const nombre = `vieja-${crypto.randomUUID()}`;
    const vieja = await openDB(nombre, 1, {
      upgrade(base) {
        base.createObjectStore('ajustes');
        base
          .createObjectStore('maestros', { keyPath: ['entidad', 'clave'] })
          .createIndex('entidad', 'entidad');
        base.createObjectStore('series', { keyPath: ['tipo', 'serie'] });
        base.createObjectStore('turnos', { keyPath: 'id' }).createIndex('estado', 'estado');
        base.createObjectStore('movimientos', { keyPath: 'id' }).createIndex('turno', 'turnoId');
        const cuentas = base.createObjectStore('cuentas', { keyPath: 'id' });
        cuentas.createIndex('estado', 'estado');
        cuentas.createIndex('turno', 'turnoId');
        base.createObjectStore('comprobantes', { keyPath: 'id' });
        base.createObjectStore('autorizaciones', { keyPath: 'id' });
        base.createObjectStore('cola', { keyPath: 'secuencia' });
        base.createObjectStore('rechazos', { keyPath: 'operacionUuid' });
        base.createObjectStore('intentos', { keyPath: 'usuarioId' });
      },
    });
    await vieja.put('cuentas', {
      id: 'c1',
      estado: 'abierta',
      turnoId: 't1',
      lineas: [{ id: 'l1', nombre: 'Lomo saltado', cantidadMil: 2000 }],
    });
    await vieja.put('cola', { secuencia: 9, operacionUuid: 'o9' });
    await vieja.put('series', { tipo: '03', serie: 'B001', ultimoCorrelativo: 41 });
    vieja.close();
    const nueva = await abrirBase(nombre);
    expect(await nueva.get('cuentas', 'c1')).toMatchObject({
      estado: 'abierta',
      operacionUuid: null,
      anulacion: null,
      lineas: [{ id: 'l1', cantidadMil: 2000, cortesia: null }],
    });
    expect(await nueva.count('cola')).toBe(1);
    expect((await nueva.get('series', ['03', 'B001']))?.ultimoCorrelativo).toBe(41);
  });
});
