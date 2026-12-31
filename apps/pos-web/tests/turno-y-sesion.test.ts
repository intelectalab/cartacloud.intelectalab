import { describe, expect, it } from 'vitest';
import { autorizar, entrar } from '../src/operaciones/sesion';
import { abrirTurno, declararArqueo, moverCaja } from '../src/operaciones/turno';
import { CAJERO, MOZO, PIN, SUPERVISOR } from './apoyo/datos';
import { conTurno, crearPuesto, falla, pedir, vender } from './apoyo/puesto';

const contado = (efectivo: number) => ({
  efectivo,
  tarjeta: 0,
  yape: 0,
  plin: 0,
  transferencia: 0,
  tarjeta_regalo: 0,
});
const permiso = (puesto: Parameters<typeof autorizar>[0], objetoId: string) =>
  autorizar(puesto, {
    usuarioId: SUPERVISOR,
    pin: PIN,
    capacidad: 'turno.cerrar_con_faltante',
    solicitadoPor: CAJERO,
    objetoTipo: 'turno_caja',
    objetoId,
  });

describe('turno', () => {
  it('abre uno solo por caja', async () => {
    const puesto = await conTurno();
    expect(await falla(abrirTurno(puesto, CAJERO, 0))).toBe('turno_ya_abierto');
    expect(await falla(abrirTurno(await crearPuesto(), MOZO, 0))).toBe('sin_permiso');
    expect(await falla(abrirTurno(await crearPuesto(), CAJERO, -1))).toBe('monto_invalido');
  });

  it('no cierra con cuentas abiertas, y no muestra la diferencia', async () => {
    const puesto = await conTurno();
    await pedir(puesto);
    const cierre = await declararArqueo(puesto, CAJERO, {
      declarado: contado(5000),
      hayRed: false,
    });
    expect(cierre).toMatchObject({ impedimentos: ['ventas_por_cobrar'], detalle: null });
    expect(cierre.turno).toMatchObject({ estado: 'abierto', declaraciones: [] });
  });

  it('con red y cola pendiente no cierra; sin red sí', async () => {
    const puesto = await conTurno();
    await vender(puesto);
    const conRed = await declararArqueo(puesto, CAJERO, {
      declarado: contado(5800),
      hayRed: true,
    });
    expect(conRed).toMatchObject({ impedimentos: ['cola_pendiente'], colaPendiente: 3 });
    const sinRed = await declararArqueo(puesto, CAJERO, {
      declarado: contado(5800),
      hayRed: false,
    });
    expect(sinRed.turno.estado).toBe('cerrado_local');
    const cola = await puesto.base.getAll('cola');
    expect(cola.at(-1)?.tipo).toBe('turno.cerrar');
  });

  it('un faltante sobre el tope pide autorización y conserva las dos declaraciones', async () => {
    const puesto = await conTurno();
    await vender(puesto);
    await moverCaja(puesto, CAJERO, { tipo: 'egreso', montoCent: 300, causa: 'Hielo' });
    const primera = await declararArqueo(puesto, CAJERO, {
      declarado: contado(4999),
      hayRed: false,
    });
    expect(primera.impedimentos).toEqual(['faltante_sin_autorizacion']);
    expect(primera.detalle?.[0]).toEqual({
      formaPago: 'efectivo',
      esperadoCent: 5500,
      declaradoCent: 4999,
    });
    const segunda = await declararArqueo(puesto, CAJERO, {
      declarado: contado(5500),
      hayRed: false,
    });
    expect(segunda).toMatchObject({
      impedimentos: ['segunda_declaracion_sin_autorizacion'],
      detalle: null,
    });
    const autorizacion = await permiso(puesto, primera.turno.id);
    const tercera = await declararArqueo(puesto, CAJERO, {
      declarado: contado(4999),
      hayRed: false,
      autorizacion,
    });
    expect(tercera.turno.estado).toBe('cerrado_local');
    expect(tercera.turno.declaraciones.map(({ numero }) => numero)).toEqual([1, 2]);
  });

  it('justo en el tope cierra', async () => {
    const puesto = await conTurno();
    const cierre = await declararArqueo(puesto, CAJERO, {
      declarado: contado(4500),
      hayRed: false,
    });
    expect(cierre.turno.estado).toBe('cerrado_local');
  });

  it('un movimiento exige causa', async () => {
    const puesto = await conTurno();
    expect(
      await falla(moverCaja(puesto, CAJERO, { tipo: 'egreso', montoCent: 300, causa: ' ' })),
    ).toBe('causa_faltante');
  });
});

describe('entrar', () => {
  it('valida el PIN sin red', async () => {
    const puesto = await crearPuesto();
    expect((await entrar(puesto, CAJERO, PIN)).nombre).toBe('Rosa Quispe');
    expect(await falla(entrar(puesto, CAJERO, '0000'))).toBe('pin_incorrecto');
    expect(await falla(entrar(puesto, CAJERO, null))).toBe('pin_incorrecto');
  });

  it('cinco fallos bloquean cinco minutos, aunque se cierre el navegador', async () => {
    const puesto = await crearPuesto();
    for (let i = 0; i < 5; i++) await falla(entrar(puesto, CAJERO, '0000'));
    await puesto.reabrir();
    expect(await falla(entrar(puesto, CAJERO, PIN))).toBe('demasiados_intentos');
    expect((await puesto.base.getAll('cola'))[0]?.datos).toMatchObject({
      accion: 'pos.fallar_pin',
    });
    puesto.avanzar(5 * 60_000);
    expect((await entrar(puesto, CAJERO, PIN)).id).toBe(CAJERO);
  });

  it('autoriza solo quien tiene el permiso', async () => {
    const puesto = await crearPuesto();
    const pedido = {
      pin: PIN,
      capacidad: 'descuento.sobre_tope',
      solicitadoPor: CAJERO,
      objetoTipo: 'venta',
      objetoId: 'x',
    };
    expect(await falla(autorizar(puesto, { ...pedido, usuarioId: CAJERO }))).toBe('sin_permiso');
    expect((await autorizar(puesto, { ...pedido, usuarioId: SUPERVISOR })).autorizadoPor).toBe(
      SUPERVISOR,
    );
  });
});
