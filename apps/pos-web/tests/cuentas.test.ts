import { describe, expect, it } from 'vitest';
import {
  agregarProducto,
  cambiarCantidad,
  descontar,
  dividirPorItem,
  pedirLaCuenta,
  quitarLinea,
  transferir,
  unir,
} from '../src/operaciones/cuentas';
import { autorizar } from '../src/operaciones/sesion';
import { CAJERO, MOZO, PIN, SUPERVISOR } from './apoyo/datos';
import { conTurno, crearPuesto, falla, pedir } from './apoyo/puesto';

const lomo = (modificadores: number[]) => ({
  destino: { canal: 'salon' as const, mesaId: 1 },
  productoId: 1,
  modificadores,
  nota: '',
  cantidad: 1,
});

describe('tomar pedido', () => {
  it('sin turno abierto no toma pedidos', async () => {
    expect(await falla(pedir(await crearPuesto()))).toBe('sin_turno');
  });

  it('copia nombre y precio, y junta lo que es igual', async () => {
    const puesto = await conTurno();
    const primera = await pedir(puesto);
    const segunda = await pedir(puesto);
    expect(segunda.id).toBe(primera.id);
    expect(segunda.lineas).toHaveLength(1);
    expect(segunda.lineas[0]).toMatchObject({
      nombre: 'Chicha morada',
      precioCent: 800,
      cantidadMil: 2000,
    });
  });

  it('usa el precio que ya rige y el de la lista más específica', async () => {
    const puesto = await conTurno();
    const llevar = await agregarProducto(puesto, CAJERO, {
      destino: { canal: 'para_llevar' },
      productoId: 2,
      modificadores: [],
      nota: '',
      cantidad: 1,
    });
    expect(llevar.lineas[0]?.precioCent).toBe(700);
  });

  it('no agrega sin la opción obligatoria ni con opciones de más', async () => {
    const puesto = await conTurno();
    expect(await falla(agregarProducto(puesto, CAJERO, lomo([])))).toBe('opciones_invalidas');
    expect(await falla(agregarProducto(puesto, CAJERO, lomo([1, 2])))).toBe('opciones_invalidas');
    expect(await falla(agregarProducto(puesto, CAJERO, lomo([99])))).toBe('opciones_invalidas');
    expect((await agregarProducto(puesto, CAJERO, lomo([2]))).lineas[0]?.modificadores).toEqual([
      { modificadorId: 2, nombre: 'Con huevo', precioCent: 300 },
    ]);
  });

  it('no vende agotados ni productos sin precio', async () => {
    const puesto = await conTurno();
    expect(await falla(pedir(puesto, 3))).toBe('producto_agotado');
    expect(await falla(pedir(puesto, 5))).toBe('producto_sin_precio');
  });

  it('numera los pedidos del día y reinicia al día siguiente', async () => {
    const puesto = await conTurno();
    expect((await pedir(puesto, 2, null)).numeroPedido).toBe(1);
    expect((await pedir(puesto, 2, null)).numeroPedido).toBe(2);
    expect((await pedir(puesto, 2, 1)).numeroPedido).toBeNull();
  });

  it('quitar la última línea libera la mesa y queda en la bitácora', async () => {
    const puesto = await conTurno();
    const { id, lineas } = await pedir(puesto);
    const cuenta = await quitarLinea(puesto, CAJERO, {
      cuentaId: id,
      lineaId: lineas[0]?.id ?? '',
    });
    expect(cuenta.estado).toBe('sin_venta');
    const cola = await puesto.base.getAll('cola');
    expect(cola.at(-1)).toMatchObject({
      tipo: 'bitacora.local',
      datos: { accion: 'pos.quitar_item' },
    });
    expect((await pedir(puesto)).id).not.toBe(id);
  });

  it('cambiar la cantidad no admite cero', async () => {
    const puesto = await conTurno();
    const { id, lineas } = await pedir(puesto);
    const lineaId = lineas[0]?.id ?? '';
    expect(
      await falla(cambiarCantidad(puesto, CAJERO, { cuentaId: id, lineaId, cantidad: 0 })),
    ).toBe('cantidad_invalida');
    const cuenta = await cambiarCantidad(puesto, CAJERO, { cuentaId: id, lineaId, cantidad: 5 });
    expect(cuenta.lineas[0]?.cantidadMil).toBe(5000);
  });
});

describe('dividir, unir y transferir', () => {
  it('divide por ítem parte de una cantidad y vuelve a unir', async () => {
    const puesto = await conTurno();
    await pedir(puesto);
    const { id, lineas } = await pedir(puesto);
    const [original, nueva] = await dividirPorItem(puesto, CAJERO, {
      cuentaId: id,
      lineas: [{ lineaId: lineas[0]?.id ?? '', cantidad: 1 }],
    });
    expect([original.lineas[0]?.cantidadMil, nueva.lineas[0]?.cantidadMil]).toEqual([1000, 1000]);
    expect(nueva.mesaId).toBe(1);
    expect(nueva.lineas[0]?.id).not.toBe(original.lineas[0]?.id);

    const unida = await unir(puesto, CAJERO, [nueva.id, original.id]);
    expect(unida.lineas).toHaveLength(2);
    expect(await puesto.base.countFromIndex('cuentas', 'estado', 'abierta')).toBe(1);
  });

  it('no deja una cuenta vacía al dividir', async () => {
    const puesto = await conTurno();
    const { id, lineas } = await pedir(puesto);
    expect(
      await falla(
        dividirPorItem(puesto, CAJERO, {
          cuentaId: id,
          lineas: [{ lineaId: lineas[0]?.id ?? '', cantidad: 1 }],
        }),
      ),
    ).toBe('division_invalida');
  });

  it('al dividir, un descuento en soles se reparte sin perder céntimos', async () => {
    const puesto = await conTurno();
    await pedir(puesto);
    await pedir(puesto);
    const { id, lineas } = await pedir(puesto);
    await descontar(puesto, CAJERO, { cuentaId: id, tipo: 'monto', valor: 100 });
    const partes = await dividirPorItem(puesto, CAJERO, {
      cuentaId: id,
      lineas: [{ lineaId: lineas[0]?.id ?? '', cantidad: 1 }],
    });
    expect(partes.map(({ descuento }) => descuento?.valor)).toEqual([66, 34]);
  });

  it('une en la mesa de menor número y libera las demás', async () => {
    const puesto = await conTurno();
    const tres = await pedir(puesto, 2, 3);
    const dos = await pedir(puesto, 4, 2);
    const unida = await unir(puesto, CAJERO, [tres.id, dos.id]);
    expect(unida).toMatchObject({ id: dos.id, mesaId: 2, mesasUnidas: [3] });
    expect((await puesto.base.get('cuentas', tres.id))?.estado).toBe('unida');
    expect((await pedir(puesto, 2, 3)).id).not.toBe(tres.id);
  });

  it('transfiere solo a una mesa libre y conserva las líneas', async () => {
    const puesto = await conTurno();
    const { id, lineas } = await pedir(puesto, 2, 1);
    await pedir(puesto, 2, 2);
    expect(await falla(transferir(puesto, CAJERO, { cuentaId: id, mesaId: 2 }))).toBe(
      'mesa_ocupada',
    );
    const movida = await transferir(puesto, CAJERO, { cuentaId: id, mesaId: 3 });
    expect(movida).toMatchObject({ mesaId: 3, lineas });
  });

  it('quien no tiene permiso no divide', async () => {
    const puesto = await conTurno();
    const { id } = await pedir(puesto);
    expect(await falla(transferir(puesto, MOZO, { cuentaId: id, mesaId: 3 }))).toBe('sin_permiso');
  });

  it('pedir la cuenta marca la mesa y pedir algo más la desmarca', async () => {
    const puesto = await conTurno();
    const { id } = await pedir(puesto);
    expect((await pedirLaCuenta(puesto, CAJERO, id)).porCobrarDesde).not.toBeNull();
    expect((await pedir(puesto)).porCobrarDesde).toBeNull();
  });
});

describe('descuentos', () => {
  it('hasta el tope pasa y por encima pide autorización', async () => {
    const puesto = await conTurno();
    const { id } = await pedir(puesto);
    const pedido = { cuentaId: id, tipo: 'porcentaje' as const };
    await descontar(puesto, CAJERO, { ...pedido, valor: 1000 });
    expect(await falla(descontar(puesto, CAJERO, { ...pedido, valor: 1001 }))).toBe(
      'descuento_sobre_tope',
    );
    const autorizacion = await autorizar(puesto, {
      usuarioId: SUPERVISOR,
      pin: PIN,
      capacidad: 'descuento.sobre_tope',
      solicitadoPor: CAJERO,
      objetoTipo: 'venta',
      objetoId: id,
    });
    const cuenta = await descontar(puesto, CAJERO, { ...pedido, valor: 2000, autorizacion });
    expect(cuenta.descuento).toMatchObject({ valor: 2000, autorizacionId: autorizacion.id });
    expect((await puesto.base.getAll('cola')).map(({ tipo }) => tipo)).toContain(
      'autorizacion.registrar',
    );
  });

  it('el descuento de línea y el de cuenta se miden juntos', async () => {
    const puesto = await conTurno();
    const { id, lineas } = await pedir(puesto);
    await descontar(puesto, CAJERO, {
      cuentaId: id,
      lineaId: lineas[0]?.id,
      tipo: 'porcentaje',
      valor: 1000,
    });
    expect(
      await falla(descontar(puesto, CAJERO, { cuentaId: id, tipo: 'porcentaje', valor: 500 })),
    ).toBe('descuento_sobre_tope');
  });

  it('no deja la cuenta en cero', async () => {
    const puesto = await conTurno();
    const { id } = await pedir(puesto);
    expect(
      await falla(descontar(puesto, CAJERO, { cuentaId: id, tipo: 'monto', valor: 800 })),
    ).toBe('descuento_invalido');
  });

  it('una autorización de otra cuenta no sirve', async () => {
    const puesto = await conTurno();
    const { id } = await pedir(puesto);
    const autorizacion = await autorizar(puesto, {
      usuarioId: SUPERVISOR,
      pin: PIN,
      capacidad: 'descuento.sobre_tope',
      solicitadoPor: CAJERO,
      objetoTipo: 'venta',
      objetoId: 'otra',
    });
    expect(
      await falla(
        descontar(puesto, CAJERO, { cuentaId: id, tipo: 'porcentaje', valor: 2000, autorizacion }),
      ),
    ).toBe('autorizacion_invalida');
  });
});
