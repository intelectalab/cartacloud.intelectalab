import { cleanup, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createMemoryRouter } from 'react-router';
import { describe, expect, it } from 'vitest';
import type { DatosDeSesion } from '../src/acceso/Puerta';
import { RUTAS_LISTAS } from '../src/api/rutas';
import { Panel } from '../src/Panel';
import { RUTAS_DEL_PANEL } from '../src/rutas';
import { duracion } from '../src/util/formato';
import { SESION } from './accesoDePrueba';
import { apiDePrueba } from './ejemplos';

function abrir(
  ruta: string,
  sesion: DatosDeSesion = SESION,
  respuestas: Record<string, unknown> = {},
) {
  const api = apiDePrueba(
    ({ ruta: una }) =>
      una in respuestas ? new Response(JSON.stringify(respuestas[una])) : undefined,
    { sesion },
  );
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

const CON_CALMA = { timeout: 8000 };
const cifra = async (nombre: string) =>
  (await screen.findByRole('link', { name: nombre })).closest('.cifra') as HTMLElement;
const principal = () => screen.getByRole('main').textContent;
const soloOperativo: DatosDeSesion = {
  ...SESION,
  capacidades: ['reporte.operativo'],
  capacidades_de_empresa: [],
  toda_la_empresa: false,
  locales: [{ id: 2, nombre: 'Local de prueba B' }],
};
const SIN_NADA = {
  '/v1/reportes/resumen': {
    venta_neta_cent: 0,
    anterior: null,
    cuentas: 0,
    ve_costos: true,
    costo_insumos_bp: null,
    venta_sin_costo_cent: 0,
    meta_insumos_bp: null,
    costo_laboral_bp: null,
    meta_laboral_bp: null,
    cajas_abiertas: 0,
    por_hora: [],
    platos: [],
  },
  '/v1/reportes/formas-pago': { cobrado_cent: 0, propina_cent: 0, cortesia_cent: 0, datos: [] },
  '/v1/avisos': { datos: [] },
};

describe('reportes', () => {
  it('el resumen muestra cifras exactas y lo que falta', async () => {
    abrir('/');
    await screen.findByRole('link', { name: 'Venta neta' }, CON_CALMA);
    await waitFor(async () => {
      expect((await cifra('Venta neta')).textContent).toContain('S/ 12,845.50');
    }, CON_CALMA);
    expect((await cifra('Costo laboral')).textContent).toContain('Sin datos todavía');
    expect((await cifra('Costo de insumos')).textContent).toContain('31.2');
    expect(await screen.findByText(/Incluye S\/ 50\.00 de propinas/)).toBeTruthy();
  });

  it('un día sin ventas no inventa porcentajes', async () => {
    abrir('/', SESION, SIN_NADA);
    expect(await screen.findByText('Todavía no hay ventas en este periodo')).toBeTruthy();
    expect(await screen.findByText('Nada pendiente por ahora')).toBeTruthy();
    expect((await cifra('Costo de insumos')).textContent).toContain('Sin datos todavía');
    expect(principal()).not.toContain('0 %');
  });

  it('quien no ve costos no encuentra cifras de costos ni personas', async () => {
    const { peticiones } = abrir('/', soloOperativo, {
      '/v1/reportes/resumen': {
        ...SIN_NADA['/v1/reportes/resumen'],
        ve_costos: false,
        platos: null,
      },
    });
    await screen.findByText('Todavía no hay ventas en este periodo');
    expect(screen.queryByText('Costo de insumos')).toBeNull();
    expect(screen.queryByText('Lo que más aporta')).toBeNull();
    expect(
      peticiones.find(({ ruta }) => ruta === '/v1/reportes/resumen')?.parametros['local_id'],
    ).toBe('2');
    cleanup();
    const otra = abrir('/anulaciones', soloOperativo);
    await screen.findByRole('tab', { name: 'Causas' });
    expect(screen.queryByRole('tab', { name: 'Por persona' })).toBeNull();
    expect(otra.peticiones.some(({ ruta }) => ruta === '/v1/reportes/anulaciones')).toBe(false);
  });

  it('ventas compara con el periodo anterior y lista platos y personas', async () => {
    const { usuario } = abrir('/ventas?periodo=7d');
    expect(await screen.findByText(/frente al periodo anterior/)).toBeTruthy();
    expect((await cifra('Venta del periodo')).textContent).toContain('+25');
    await usuario.click(screen.getByRole('tab', { name: 'Platos' }));
    expect(screen.getByText('S/ 9,000.00')).toBeTruthy();
    await usuario.click(screen.getByRole('tab', { name: 'Personas' }));
    expect(screen.getByText('Persona A')).toBeTruthy();
  });

  it('anulaciones muestra las causas y cuándo ocurrieron', async () => {
    const { usuario } = abrir('/anulaciones?ver=causas');
    const barras = await screen.findByRole('list', { name: 'Causas de anulación' });
    await usuario.hover(within(barras).getByText('Error'));
    expect(await screen.findByText('0 antes de enviar y 3 después')).toBeTruthy();
    expect((await cifra('Merma de servicio')).textContent).toContain('S/ 48.50');
  });

  it('la red compara locales y deja vacío lo que falta', async () => {
    abrir('/red');
    await screen.findByRole('link', { name: 'Mejor ticket' }, CON_CALMA);
    await waitFor(async () => {
      expect((await cifra('Mejor ticket')).textContent).toContain('Local de prueba A');
    }, CON_CALMA);
    expect(screen.queryByRole('link', { name: 'Regalías' })).toBeNull();
    const fila = screen
      .getAllByRole('row')
      .find((una) => una.textContent.includes('Local de prueba B')) as HTMLElement;
    expect(fila.textContent).toContain('S/ 48.00');
    expect(within(fila).getAllByText('–')).toHaveLength(3);
  });

  it('impacto dice si mejoró y qué falta medir', async () => {
    abrir('/impacto');
    expect(await screen.findByText('16 min')).toBeTruthy();
    expect(screen.getAllByText('Sin datos')).toHaveLength(2);
    expect(document.querySelectorAll('.cambio-bien')).toHaveLength(3);
    expect(document.querySelectorAll('.cambio-mal')).toHaveLength(1);
    cleanup();
    abrir('/impacto', SESION, {
      '/v1/reportes/impacto': {
        estado: 'midiendo',
        dias_de_base: 30,
        dias_medidos: 12,
        indicadores: [],
      },
    });
    expect(await screen.findByText(/Vas en el día 12 de 30/)).toBeTruthy();
  });

  it('compara la venta neta del resumen con el periodo anterior', async () => {
    abrir('/');
    expect(await screen.findByText('frente al periodo anterior')).toBeTruthy();
    expect((await cifra('Venta neta')).textContent).toContain('+25\u00a0%');
  });

  it('compara cada día con el promedio y deja ver solo los flojos', async () => {
    abrir('/ventas?ver=dias&dias=bajo');
    const titulo = await screen.findByText(/^Cada día frente a tu promedio de/);
    const tabla = within(titulo.closest('section') as HTMLElement).getByRole('table');
    expect(tabla.textContent).toContain('15/12/2026');
    expect(tabla.textContent).not.toContain('20/12/2026');
    expect(tabla.textContent).toContain('-47.4\u00a0%');
  });

  it('explica el costo laboral, el plato con menos margen y el cambio de tasa', async () => {
    abrir('/', SESION, {
      '/v1/avisos': {
        datos: [
          {
            tipo: 'costo_laboral_alto',
            local_id: 1,
            local: 'Local de prueba A',
            cantidad: 1,
            nombres: [],
            datos: {
              valor_bp: 1940,
              referencia_bp: 1900,
              desde: '2026-12-23',
              hasta: '2026-12-29',
            },
          },
          {
            tipo: 'margen_bajo',
            local_id: 1,
            local: 'Local de prueba A',
            cantidad: 1,
            nombres: ['Ceviche'],
            datos: { valor_bp: 4100, referencia_bp: 5800, producto_id: 9 },
          },
          {
            tipo: 'cambio_de_tasa',
            local_id: null,
            local: null,
            cantidad: 1,
            nombres: [],
            datos: {
              fecha: '2027-01-01',
              regimen: 'restaurante_mype',
              tasa_antes_bp: 1050,
              tasa_despues_bp: 1500,
              confirmada: false,
            },
          },
        ],
      },
    });
    const enlace = async (name: RegExp) =>
      (await screen.findByRole('link', { name })).getAttribute('href');
    expect(await enlace(/^Costo laboral sobre la meta/)).toBe('/personal?ver=equipo&local=1');
    expect(await enlace(/^Ceviche es tu plato/)).toBe('/carta/platos/9?local=1');
    expect(await enlace(/cambia el 01\/01\/2027$/)).toBe('/configuracion/impuestos');
    expect(principal()).toContain('Pasa de 10.5\u00a0% a 15\u00a0%');
    expect(principal()).toContain('Confírmalo con tu contador');
  });

  it('la campana cuenta los avisos y lleva a donde se resuelven', async () => {
    const { usuario, enrutador } = abrir('/red');
    await usuario.click(await screen.findByRole('button', { name: 'Avisos: 2' }));
    const panel = screen.getByRole('dialog', { name: 'Avisos' });
    expect(within(panel).getByText('Local de prueba A: Ají, Arroz, Pollo y 1 más')).toBeTruthy();
    await usuario.click(
      within(panel).getByRole('link', { name: '1 comprobante rechazado por SUNAT' }),
    );
    expect(enrutador.state.location.search).toBe('?local=2&ver=comprobantes&estado=rechazado');
    expect(screen.queryByRole('dialog', { name: 'Avisos' })).toBeNull();
  });

  it('escribe las duraciones de forma corta', () => {
    expect([42, 600, 3540, 5400].map(duracion)).toEqual(['42 s', '10 min', '59 min', '1 h 30 min']);
  });
});
