import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createMemoryRouter } from 'react-router';
import { describe, expect, it } from 'vitest';
import { RUTAS_LISTAS } from '../src/api/rutas';
import { Panel } from '../src/Panel';
import { lunesDe } from '../src/personal/Turnos';
import { horas } from '../src/personal/tipos';
import { RUTAS_DEL_PANEL } from '../src/rutas';
import { hoyEnLima } from '../src/util/fechas';
import { SESION } from './accesoDePrueba';
import { apiDePrueba } from './ejemplos';
import { textoVisible, tieneTextoInterno } from './textoVisible';

function abrir(ruta: string, sesion = SESION) {
  const api = apiDePrueba(undefined, { sesion });
  const enrutador = createMemoryRouter(RUTAS_DEL_PANEL, { initialEntries: [ruta] });
  render(
    <Panel
      api={{ cliente: api.cliente, listas: RUTAS_LISTAS }}
      almacen={api.almacen}
      enrutador={enrutador}
    />,
  );
  return { ...api, enrutador, usuario: userEvent.setup() };
}

const con = (...capacidades: string[]) => ({ ...SESION, capacidades });
const pulsar = async (usuario: ReturnType<typeof userEvent.setup>, nombre: string | RegExp) =>
  usuario.click(await screen.findByRole('button', { name: nombre }));
const elegir = async (
  usuario: ReturnType<typeof userEvent.setup>,
  campo: string,
  opcion: string | RegExp,
) => {
  await pulsar(usuario, new RegExp(`^${campo}:`));
  await usuario.click(await screen.findByRole('option', { name: opcion }));
};
const filaDe = async (nombre: RegExp) => screen.findByRole('row', { name: nombre });

describe('horas y semanas', () => {
  it('escribe las horas de forma legible', () => {
    expect([0, 1800, 27000, -1800, -10].map(horas)).toEqual([
      '0 h',
      '0 h 30 min',
      '7 h 30 min',
      '-0 h 30 min',
      '0 h',
    ]);
  });

  it('encuentra el lunes aunque sea de otro mes', () => {
    expect(['2026-12-31', '2026-12-28', '2027-01-03', '2027-01-04'].map(lunesDe)).toEqual([
      '2026-12-28',
      '2026-12-28',
      '2026-12-28',
      '2027-01-04',
    ]);
  });
});

describe('equipo', () => {
  it('muestra horas y costo reales, y también a quien ya no está', async () => {
    abrir('/personal');
    const ana = await filaDe(/Ana Prueba/);
    expect(ana.textContent).toContain('7 h 30 min');
    expect(ana.textContent).toContain('S/ 90.00');
    expect(ana.textContent).toContain('Marcas por corregir');
    expect(
      within(await filaDe(/Persona retirada/)).queryByRole('button', { name: /Cambiar/ }),
    ).toBe(null);
    expect(tieneTextoInterno(textoVisible(document))).toBeNull();
  });

  it('guarda el costo por hora en céntimos', async () => {
    const { usuario, peticiones } = abrir('/personal?local=1');
    await pulsar(usuario, 'Cambiar el costo por hora de Carla Prueba');
    await usuario.type(screen.getByLabelText('Costo por hora'), '12.5');
    await pulsar(usuario, 'Guardar');
    await waitFor(async () => {
      expect((await filaDe(/Carla Prueba/)).textContent).toContain('S/ 12.50');
    });
    expect(peticiones.find(({ metodo }) => metodo === 'PATCH')).toMatchObject({
      ruta: '/v1/personal/13',
      cuerpo: { costo_hora_cent: 1250, local_id: 1 },
    });
  });
});

describe('turnos', () => {
  it('pide un local antes de programar', async () => {
    const { usuario } = abrir('/personal?ver=turnos');
    expect(await screen.findByText('Elige un local para ver sus turnos')).toBeTruthy();
    const panel = within(screen.getByRole('tabpanel'));
    await usuario.click(panel.getByRole('button', { name: /^Local:/ }));
    await usuario.click(await screen.findByRole('option', { name: 'Local de prueba A' }));
    expect(await screen.findByRole('group', { name: 'Turnos de la semana' })).toBeTruthy();
  });

  it('programa, cambia y anula un turno, y el costo se mueve con él', async () => {
    const { usuario, peticiones } = abrir('/personal?ver=turnos&local=1');
    await pulsar(usuario, 'Agregar turno a Ana Prueba el lunes');
    await elegir(usuario, 'Entra', '18:00');
    await elegir(usuario, 'Sale', '02:00');
    await pulsar(usuario, 'Guardar');
    expect(await screen.findByText(/^1\.92/)).toBeTruthy();
    expect(peticiones.find(({ metodo }) => metodo === 'POST')).toMatchObject({
      ruta: '/v1/turnos-personal',
      cuerpo: {
        usuario_id: 11,
        local_id: 1,
        fecha: lunesDe(hoyEnLima()),
        inicio: '18:00',
        fin: '02:00',
        puesto: 'Cocina',
      },
    });
    const venta = screen.getByLabelText('Venta esperada');
    await usuario.clear(venta);
    await usuario.type(venta, '960');
    expect(screen.getByText(/^10\s%/)).toBeTruthy();

    await pulsar(usuario, 'Ana Prueba, Lunes de 18:00 a 02:00');
    await elegir(usuario, 'Sale', '01:00');
    await pulsar(usuario, 'Guardar');
    await pulsar(usuario, 'Ana Prueba, Lunes de 18:00 a 01:00');
    await pulsar(usuario, 'Anular turno');
    await usuario.type(await screen.findByLabelText('Motivo'), 'Pidió descanso');
    await pulsar(usuario, 'Anular turno');
    await waitFor(() => {
      expect(screen.queryByRole('button', { name: /^Ana Prueba, Lunes/ })).toBeNull();
    });
  });

  it('no programa a quien no tiene costo por hora', async () => {
    abrir('/personal?ver=turnos&local=1');
    const boton = await screen.findByRole('button', {
      name: 'Agregar turno a Carla Prueba el lunes',
    });
    expect(boton.getAttribute('aria-disabled')).toBe('true');
  });
});

describe('marcas', () => {
  it('corrige una hora con motivo y conserva la zona de Lima', async () => {
    const { usuario, peticiones } = abrir('/personal?ver=marcas&local=1');
    expect((await filaDe(/Ana Prueba/)).textContent).toContain('Falta la salida');
    await pulsar(usuario, 'Corregir la hora');
    const hora = screen.getByLabelText<HTMLInputElement>('Hora');
    expect(hora.value).toBe('18:05');
    await usuario.clear(hora);
    await usuario.type(hora, '25:00');
    await usuario.type(screen.getByLabelText('Motivo'), 'Entró antes');
    await pulsar(usuario, 'Guardar');
    expect(await screen.findByText('Escribe la hora como 18:05.')).toBeTruthy();
    await usuario.clear(hora);
    await usuario.type(hora, '17:50');
    await pulsar(usuario, 'Guardar');
    await screen.findByText(/Entró antes/);
    expect(peticiones.find(({ metodo }) => metodo === 'POST')?.cuerpo).toEqual({
      ocurrido_en: '2026-12-30T17:50:00-05:00',
      motivo: 'Entró antes',
    });
  });

  it('agrega la salida que falta', async () => {
    const { usuario, peticiones } = abrir(
      '/personal?ver=marcas&local=1&periodo=2026-12-30_2026-12-30',
    );
    await waitFor(() => {
      expect(
        screen.getByRole('button', { name: 'Agregar marca' }).getAttribute('aria-disabled'),
      ).toBeNull();
    });
    await pulsar(usuario, 'Agregar marca');
    await elegir(usuario, 'Persona', /Ana Prueba/);
    await elegir(usuario, 'Marca', 'Salida');
    await usuario.type(screen.getByLabelText('Hora'), '23:10');
    await usuario.type(screen.getByLabelText('Motivo'), 'Olvidó marcar');
    await pulsar(usuario, 'Guardar');
    await screen.findByText(/Olvidó marcar/);
    expect(peticiones.find(({ metodo }) => metodo === 'POST')?.cuerpo).toEqual({
      usuario_id: 11,
      local_id: 1,
      tipo: 'salida',
      ocurrido_en: '2026-12-30T23:10:00-05:00',
      motivo: 'Olvidó marcar',
    });
  });
});

describe('reparto', () => {
  it('calcula, muestra a cada persona y cierra con la misma revisión', async () => {
    const { usuario, peticiones } = abrir(
      '/personal?ver=reparto&local=1&periodo=2026-12-16_2026-12-30',
    );
    await pulsar(usuario, 'Repartir');
    await elegir(usuario, 'Cómo se reparte', 'Por horas y puesto');
    await pulsar(usuario, 'Calcular');
    const peso = await screen.findByLabelText('Peso de Mozo');
    await usuario.clear(peso);
    await usuario.type(peso, '150');
    expect(
      screen.getByRole('button', { name: 'Cerrar reparto' }).getAttribute('aria-disabled'),
    ).toBe('true');
    await pulsar(usuario, 'Calcular');
    expect(await screen.findByText('S/ 75.00')).toBeTruthy();
    await pulsar(usuario, 'Cerrar reparto');
    const confirmacion = within(await screen.findByRole('dialog', { name: 'Cerrar reparto' }));
    await usuario.click(confirmacion.getByRole('button', { name: 'Cerrar reparto' }));
    expect(await screen.findByText('16/12/2026 al 30/12/2026')).toBeTruthy();
    expect(peticiones.filter(({ metodo }) => metodo === 'POST').at(-1)).toMatchObject({
      ruta: '/v1/liquidaciones/propinas',
      cuerpo: {
        local_id: 1,
        desde: '2026-12-16',
        hasta: '2026-12-30',
        regla: 'horas_ponderadas',
        factores: [
          { puesto: 'Cocina', factor_bp: 10000 },
          { puesto: 'Mozo', factor_bp: 15000 },
        ],
        revision: 'r1',
      },
    });
  });

  it('dice qué falta y no deja cerrar', async () => {
    const { usuario } = abrir('/personal?ver=reparto&local=1');
    await pulsar(usuario, 'Repartir');
    await pulsar(usuario, 'Calcular');
    expect(await screen.findByText('Elige un periodo que termine antes de hoy.')).toBeTruthy();
    expect(
      screen.getByRole('button', { name: 'Cerrar reparto' }).getAttribute('aria-disabled'),
    ).toBe('true');
  });

  it('el detalle avisa si entró dinero después de cerrar', async () => {
    abrir('/personal/propinas/1');
    expect(await screen.findByText('Propina del 01/12/2026 al 15/12/2026')).toBeTruthy();
    expect(screen.getByText('S/ 5.00')).toBeTruthy();
  });
});

describe('permisos', () => {
  it('quien solo reparte propinas no ve costos ni el recargo', async () => {
    const { peticiones } = abrir('/personal', con('propina.liquidar'));
    expect(await screen.findByRole('tab', { name: 'Reparto' })).toBeTruthy();
    await screen.findByText('01/12/2026 al 15/12/2026');
    expect(screen.queryByRole('tab', { name: 'Equipo' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Recargo al consumo' })).toBeNull();
    expect(peticiones.filter(({ ruta }) => /personal|costo|recargos/.test(ruta))).toEqual([]);
  });

  it('quien programa turnos no ve el reparto', async () => {
    abrir('/personal', con('personal.programar'));
    expect(await screen.findByRole('tab', { name: 'Equipo' })).toBeTruthy();
    expect(screen.queryByRole('tab', { name: 'Reparto' })).toBeNull();
  });

  it('sin permiso de reportes operativos no se piden cajas ni arqueos', async () => {
    const { peticiones } = abrir('/caja', con('dispositivo.registrar'));
    expect(await screen.findByRole('tab', { name: 'Comprobantes' })).toBeTruthy();
    expect(screen.queryByRole('tab', { name: 'Arqueos' })).toBeNull();
    expect(peticiones.filter(({ ruta }) => /turnos|cajas/.test(ruta))).toEqual([]);
  });
});

describe('cajas y arqueos', () => {
  it('muestra qué cajas están abiertas', async () => {
    abrir('/caja');
    expect((await filaDe(/^Caja de prueba/)).textContent).toContain('Abierto');
    expect((await filaDe(/^Caja sin usar/)).textContent).toContain('Todavía no se conecta');
  });

  it('abre un arqueo con lo esperado, lo contado y quién lo autorizó', async () => {
    const { usuario } = abrir('/caja?ver=arqueos');
    expect((await filaDe(/Caja de prueba/)).textContent).toContain('Falta S/ 10.00');
    await usuario.click(screen.getByRole('link', { name: '30/12/2026' }));
    expect((await filaDe(/Efectivo/)).textContent).toContain('S/ 240.00');
    expect((await filaDe(/Yape/)).textContent).toContain('Cuadra');
    expect(screen.getByText('Compra de hielo')).toBeTruthy();
    expect(screen.getByText(/Autorizó Ana Prueba/)).toBeTruthy();
    expect(tieneTextoInterno(textoVisible(document))).toBeNull();
  });
});
