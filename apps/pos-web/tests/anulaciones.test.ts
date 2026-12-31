import { describe, expect, it } from 'vitest';
import { cobrar } from '../src/operaciones/cobro';
import { ponerCortesia } from '../src/operaciones/cortesias';
import { agregarProducto, descontar } from '../src/operaciones/cuentas';
import { anularVenta } from '../src/operaciones/anulacion';
import { autorizar } from '../src/operaciones/sesion';
import { abrirTurno, declararArqueo } from '../src/operaciones/turno';
import type { Puesto } from '../src/operaciones/puesto';
import { CAJERO, MOZO, PIN, SUPERVISOR } from './apoyo/datos';
import { conTurno, enEfectivo, falla, pedir, vender } from './apoyo/puesto';

const pedirPermiso = (puesto: Puesto, capacidad: string, objetoId: string) =>
  autorizar(puesto, {
    usuarioId: SUPERVISOR,
    pin: PIN,
    capacidad,
    solicitadoPor: CAJERO,
    objetoTipo: 'venta',
    objetoId,
  });
const enCola = async (puesto: Puesto, tipo: string) =>
  (await puesto.base.getAll('cola')).filter((operacion) => operacion.tipo === tipo);
const contado = { tarjeta: 0, yape: 0, plin: 0, transferencia: 0, tarjeta_regalo: 0 };

describe('anular una venta cobrada', () => {
  it('en el mismo turno deja de contar en lo esperado y no toca el correlativo', async () => {
    const puesto = await conTurno();
    const { cuenta } = await vender(puesto);
    const autorizacion = await pedirPermiso(puesto, 'comprobante.anular', cuenta.id);
    const anulada = await anularVenta(puesto, CAJERO, {
      cuentaId: cuenta.id,
      motivo: ' Pidió otra cosa ',
      autorizacion,
    });
    expect(anulada).toMatchObject({
      estado: 'anulada',
      anulacion: { motivo: 'Pidió otra cosa', autorizacionId: autorizacion.id },
    });
    expect(await puesto.base.count('movimientos')).toBe(0);
    const { comprobantes } = await vender(puesto);
    expect(comprobantes[0]?.correlativo).toBe(2);
    const { turno, detalle } = await declararArqueo(puesto, CAJERO, {
      declarado: { ...contado, efectivo: 5800 },
      hayRed: false,
    });
    expect(turno.estado).toBe('cerrado_local');
    expect(detalle?.[0]).toMatchObject({ esperadoCent: 5800, declaradoCent: 5800 });
  });

  it('sube detrás de la venta y de su autorización, y depende de ellas', async () => {
    const puesto = await conTurno();
    const { cuenta } = await vender(puesto);
    const autorizacion = await pedirPermiso(puesto, 'comprobante.anular', cuenta.id);
    await anularVenta(puesto, CAJERO, { cuentaId: cuenta.id, motivo: 'Error', autorizacion });
    const cola = await puesto.base.getAll('cola');
    expect(cola.map(({ tipo }) => tipo)).toEqual([
      'turno.abrir',
      'venta.registrar',
      'comprobante.emitir',
      'autorizacion.registrar',
      'venta.anular',
    ]);
    const venta = cola[1]?.operacionUuid;
    expect(cola[4]?.dependeDe).toEqual([cola[0]?.operacionUuid, venta, cola[3]?.operacionUuid]);
    expect(cola[4]?.datos).toMatchObject({
      ventaId: cuenta.id,
      motivo: 'Error',
      devolucionId: null,
    });
  });

  it('en otro turno devuelve el efectivo como una salida de ese turno', async () => {
    const puesto = await conTurno();
    const { cuenta } = await vender(puesto);
    await declararArqueo(puesto, CAJERO, {
      declarado: { ...contado, efectivo: 5800 },
      hayRed: false,
    });
    const nuevo = await abrirTurno(puesto, CAJERO, 10_000);
    const autorizacion = await pedirPermiso(puesto, 'comprobante.anular', cuenta.id);
    await anularVenta(puesto, CAJERO, { cuentaId: cuenta.id, motivo: 'Error', autorizacion });
    const [salida] = await puesto.base.getAll('movimientos');
    expect(salida).toMatchObject({ turnoId: nuevo.id, tipo: 'egreso', montoCent: 800 });
    expect(await enCola(puesto, 'caja.movimiento')).toHaveLength(0);
    expect((await enCola(puesto, 'venta.anular'))[0]?.datos['devolucionId']).toBe(salida?.id);
    const { detalle } = await declararArqueo(puesto, CAJERO, {
      declarado: { ...contado, efectivo: 9200 },
      hayRed: false,
    });
    expect(detalle?.[0]?.esperadoCent).toBe(9200);
  });

  it('exige motivo, turno, la autorización de esa venta y que no esté anulada', async () => {
    const puesto = await conTurno();
    const { cuenta } = await vender(puesto);
    const autorizacion = await pedirPermiso(puesto, 'comprobante.anular', cuenta.id);
    const con = (cambios: object) =>
      falla(
        anularVenta(puesto, CAJERO, {
          cuentaId: cuenta.id,
          motivo: 'Error',
          autorizacion,
          ...cambios,
        }),
      );
    expect(await con({ motivo: '  ' })).toBe('motivo_faltante');
    expect(await con({ autorizacion: { ...autorizacion, objetoId: 'otra' } })).toBe(
      'autorizacion_invalida',
    );
    expect(await con({ autorizacion: { ...autorizacion, capacidad: 'cortesia.aplicar' } })).toBe(
      'autorizacion_invalida',
    );
    expect(await enCola(puesto, 'venta.anular')).toHaveLength(0);
    expect(await con({})).toBe('no falló');
    expect(await con({})).toBe('venta_no_disponible');
    expect(await enCola(puesto, 'venta.anular')).toHaveLength(1);
    const abierta = await pedir(puesto, 2, null);
    expect(await con({ cuentaId: abierta.id })).toBe('venta_no_disponible');
  });

  it('quien no cobra no puede pedirla', async () => {
    const puesto = await conTurno();
    const { cuenta } = await vender(puesto);
    const autorizacion = await pedirPermiso(puesto, 'comprobante.anular', cuenta.id);
    expect(
      await falla(
        anularVenta(puesto, MOZO, { cuentaId: cuenta.id, motivo: 'Error', autorizacion }),
      ),
    ).toBe('sin_permiso');
  });
});

describe('cortesías', () => {
  const invitar = async (puesto: Puesto, cuentaId: string, lineaId: string, cantidad = 1) =>
    ponerCortesia(puesto, CAJERO, {
      cuentaId,
      lineaId,
      cantidad,
      causa: 'Cumpleaños',
      autorizacion: await pedirPermiso(puesto, 'cortesia.aplicar', cuentaId),
    });

  it('sobre el tope no se aplica sin autorización', async () => {
    const puesto = await conTurno();
    const { id, lineas } = await pedir(puesto);
    const lineaId = lineas[0]?.id ?? '';
    const pedido = { cuentaId: id, lineaId, cantidad: 1, causa: 'Cumpleaños' };
    expect(await falla(ponerCortesia(puesto, CAJERO, pedido))).toBe('cortesia_sobre_tope');
    expect(await falla(ponerCortesia(puesto, CAJERO, { ...pedido, causa: ' ' }))).toBe(
      'motivo_faltante',
    );
    const conCortesia = await invitar(puesto, id, lineaId);
    expect(conCortesia.lineas[0]?.cortesia).toMatchObject({ causa: 'Cumpleaños' });
  });

  it('el tope cuenta todas las cortesías sin autorizar de la cuenta', async () => {
    const puesto = await conTurno();
    const fila = await puesto.base.get('maestros', ['usuario', String(CAJERO)]);
    if (fila) {
      const topes = { descuentoBp: 1000, cortesiaCent: 1000, faltanteCent: 500 };
      await puesto.base.put('maestros', { ...fila, datos: { ...fila.datos, topes } });
    }
    const { id } = await pedir(puesto);
    const { lineas } = await pedir(puesto, 4);
    const invitarSinPermiso = (i: number) =>
      ponerCortesia(puesto, CAJERO, {
        cuentaId: id,
        lineaId: lineas[i]?.id ?? '',
        cantidad: 1,
        causa: 'Demora',
      });
    expect((await invitarSinPermiso(0)).lineas[0]?.cortesia?.autorizacionId).toBeNull();
    expect(await falla(invitarSinPermiso(1))).toBe('cortesia_sobre_tope');
  });

  it('la venta la lleva en cero con su causa y el comprobante no la cobra', async () => {
    const puesto = await conTurno();
    await pedir(puesto);
    const { id, lineas } = await pedir(puesto, 4);
    await invitar(puesto, id, lineas[0]?.id ?? '');
    const { comprobantes } = await cobrar(puesto, CAJERO, {
      cuentaId: id,
      bolsas: 0,
      partes: [enEfectivo(500)],
    });
    expect(comprobantes[0]?.lineas.map(({ descripcion }) => descripcion)).toEqual([
      'Pan artesanal',
    ]);
    const [venta] = await enCola(puesto, 'venta.registrar');
    expect(venta?.datos['lineas']).toMatchObject([
      { esCortesia: true, cortesiaCausa: 'Cumpleaños', totalCent: 0, descuentoCent: 800 },
      { esCortesia: false, totalCent: 500, descuentoCent: 0 },
    ]);
    expect(venta?.datos['totales']).toMatchObject({ consumoCent: 500, descuentoCent: 800 });
  });

  it('invitar solo una parte separa la línea', async () => {
    const puesto = await conTurno();
    await pedir(puesto);
    const { id, lineas } = await pedir(puesto);
    const { lineas: quedan } = await invitar(puesto, id, lineas[0]?.id ?? '', 1);
    expect(quedan.map(({ cantidadMil, cortesia }) => [cantidadMil, cortesia !== null])).toEqual([
      [1000, false],
      [1000, true],
    ]);
    expect(new Set(quedan.map((linea) => linea.id)).size).toBe(2);
    const otra = await pedir(puesto);
    expect(otra.lineas.map(({ cantidadMil }) => cantidadMil)).toEqual([2000, 1000]);
  });

  it('una cuenta toda en cortesía se cierra sin pago ni comprobante', async () => {
    const puesto = await conTurno();
    const { id, lineas } = await pedir(puesto);
    await invitar(puesto, id, lineas[0]?.id ?? '');
    const { cuenta, comprobantes } = await cobrar(puesto, CAJERO, {
      cuentaId: id,
      bolsas: 0,
      partes: [],
    });
    expect(cuenta).toMatchObject({ estado: 'cobrada', totalCent: 0, pagos: [] });
    expect(comprobantes).toEqual([]);
    expect(await enCola(puesto, 'comprobante.emitir')).toHaveLength(0);
    expect((await puesto.base.getAll('series')).every((una) => una.ultimoCorrelativo === 0)).toBe(
      true,
    );
  });

  it('no se mezcla con un descuento y no gasta el tope de descuento de la cuenta', async () => {
    const puesto = await conTurno();
    await pedir(puesto);
    const { id, lineas } = await pedir(puesto, 4);
    await descontar(puesto, CAJERO, {
      cuentaId: id,
      lineaId: lineas[0]?.id,
      tipo: 'porcentaje',
      valor: 1000,
    });
    const { lineas: invitadas } = await invitar(puesto, id, lineas[0]?.id ?? '');
    expect(invitadas[0]?.descuento).toBeNull();
    const conDescuento = await descontar(puesto, CAJERO, {
      cuentaId: id,
      tipo: 'porcentaje',
      valor: 1000,
    });
    expect(conDescuento.descuento?.autorizacionId).toBeNull();
    expect(
      await falla(
        descontar(puesto, CAJERO, {
          cuentaId: id,
          lineaId: lineas[0]?.id,
          tipo: 'porcentaje',
          valor: 500,
        }),
      ),
    ).toBe('descuento_invalido');
  });

  it('se retira y la línea vuelve a cobrarse', async () => {
    const puesto = await conTurno();
    const { id, lineas } = await pedir(puesto);
    await invitar(puesto, id, lineas[0]?.id ?? '');
    const { lineas: quedan } = await ponerCortesia(puesto, CAJERO, {
      cuentaId: id,
      lineaId: lineas[0]?.id ?? '',
      cantidad: 1,
      causa: null,
    });
    expect(quedan[0]?.cortesia).toBeNull();
    const agregada = await agregarProducto(puesto, CAJERO, {
      destino: { cuentaId: id },
      productoId: 2,
      modificadores: [],
      nota: '',
      cantidad: 1,
    });
    expect(agregada.lineas).toHaveLength(1);
  });
});
