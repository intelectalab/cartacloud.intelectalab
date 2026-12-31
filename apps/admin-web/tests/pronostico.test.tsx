import { cleanup, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createMemoryRouter } from 'react-router';
import { describe, expect, it } from 'vitest';
import type { DatosDeSesion } from '../src/acceso/Puerta';
import { RUTAS_LISTAS } from '../src/api/rutas';
import { Panel } from '../src/Panel';
import { RUTAS_DEL_PANEL } from '../src/rutas';
import { SESION } from './accesoDePrueba';
import { apiDePrueba } from './ejemplos';

function abrir(
  ruta: string,
  respuestas: Record<string, unknown> = {},
  sesion: DatosDeSesion = SESION,
) {
  const api = apiDePrueba(
    ({ ruta: una }) =>
      una in respuestas ? new Response(JSON.stringify(respuestas[una])) : undefined,
    { sesion },
  );
  render(
    <Panel
      api={{ cliente: api.cliente, listas: RUTAS_LISTAS }}
      almacen={api.almacen}
      enrutador={createMemoryRouter(RUTAS_DEL_PANEL, { initialEntries: [ruta] })}
    />,
  );
  return { ...api, usuario: userEvent.setup() };
}

describe('pronóstico', () => {
  it('muestra la venta esperada y avisa si el feriado no tiene con qué compararse', async () => {
    abrir('/pronostico?local=1');
    expect(await screen.findByText('Venta que esperamos cada día')).toBeTruthy();
    expect(screen.getByText(/Todavía no hay feriados parecidos/)).toBeTruthy();
  });

  it('con pocos días dice cuántos faltan y no muestra cifras', async () => {
    abrir('/pronostico?local=1', {
      '/v1/pronostico': { estado: 'faltan_dias', dias_que_faltan: 12, dias: [] },
    });
    expect(await screen.findByText('Faltan 12 días con ventas')).toBeTruthy();
    expect(screen.getByRole('main').textContent).not.toMatch(/S\/ \d/);
    cleanup();
    abrir('/pronostico?local=1', {
      '/v1/pronostico': { estado: 'no_incluido', dias_que_faltan: 0, dias: [] },
    });
    expect(await screen.findByText('Tu plan no incluye esta función')).toBeTruthy();
  });

  it('una cifra fuera de lo habitual se marca como revisada', async () => {
    const { usuario, peticiones } = abrir('/pronostico?local=1&ver=habitual');
    expect(await screen.findByText('Vendiste menos de lo habitual')).toBeTruthy();
    expect(screen.getByText('Una desviación es una pregunta, no una acusación.')).toBeTruthy();
    await usuario.click(screen.getByRole('button', { name: /Marcar como revisado/ }));
    await waitFor(() => {
      expect(
        peticiones.some(
          ({ metodo, ruta }) => metodo === 'POST' && ruta === '/v1/anomalias/7/vista',
        ),
      ).toBe(true);
    });
  });

  it('el resumen del día solo sale a quien ve toda la empresa', async () => {
    abrir('/pronostico?local=1&ver=resumen');
    expect(await screen.findByText('Vendiste S/ 1,234.00 sin IGV en 20 cuentas.')).toBeTruthy();
    cleanup();
    abrir('/pronostico?local=1', {}, { ...SESION, toda_la_empresa: false });
    expect(await screen.findByRole('tab', { name: 'Próximos días' })).toBeTruthy();
    expect(screen.queryByRole('tab', { name: 'Resumen del día' })).toBeNull();
  });

  it('el personal sugerido es una referencia junto a lo programado', async () => {
    abrir('/personal?local=1&ver=dotacion', {
      '/v1/personal/dotacion': {
        estado: 'listo',
        dias_que_faltan: 0,
        dias: [{ fecha: '2027-01-01', franjas: [{ hora: 13, sugeridas: 3, programadas: 1 }] }],
      },
    });
    expect(await screen.findByText('3 personas')).toBeTruthy();
    expect(screen.getByText('1 persona')).toBeTruthy();
    expect(screen.getByText(/Es una referencia, no una orden/)).toBeTruthy();
  });
});
