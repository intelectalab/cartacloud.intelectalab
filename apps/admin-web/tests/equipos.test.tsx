import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createMemoryRouter } from 'react-router';
import { describe, expect, it } from 'vitest';
import { permite } from '../src/acceso/pantallasPermitidas';
import { RUTAS_LISTAS } from '../src/api/rutas';
import { Panel } from '../src/Panel';
import { RUTAS_DEL_PANEL } from '../src/rutas';
import { SESION } from './accesoDePrueba';
import { apiDePrueba } from './ejemplos';
import { textoVisible, tieneTextoInterno } from './textoVisible';

const SIN_EQUIPO = {
  caja_id: 1,
  caja: 'Caja principal',
  local_id: 1,
  local: 'Centro',
  activa: true,
  equipo: null,
  series: [],
  codigo_vence_en: null,
  series_congeladas: [],
  anteriores: [],
};

const CON_EQUIPO = {
  ...SIN_EQUIPO,
  equipo: {
    nombre: 'Tableta de la barra',
    modo: 'caja',
    desfase_ms: 900_000,
    version_app: null,
    registrado_en: '2026-12-30T15:00:00+00:00',
    ultimo_contacto: '2026-12-31T15:00:00+00:00',
  },
  series: [
    { id: 1, tipo: '03', serie: 'B002', ultimo_correlativo_recibido: 41 },
    { id: 2, tipo: '01', serie: 'F002', ultimo_correlativo_recibido: 0 },
  ],
  series_congeladas: [
    {
      tipo: '03',
      serie: 'B001',
      ultimo_correlativo_recibido: 7,
      congelada_motivo: 'Se perdió la tableta',
      congelada_en: '2026-12-30T14:00:00+00:00',
    },
  ],
  anteriores: [
    {
      nombre: 'Laptop antigua',
      registrado_en: '2026-12-01T14:00:00+00:00',
      revocado_en: '2026-12-30T14:00:00+00:00',
      revocado_motivo: 'Se perdió la tableta',
    },
  ],
};

const DEL_SALON = [
  {
    id: '6f9619ff-8b86-4d01-b42d-00cf4fc964ff',
    nombre: 'Tableta de Memo',
    modo: 'mozo',
    local: 'Centro',
    desfase_ms: 900_000,
    ultimo_contacto: '2026-12-31T15:00:00+00:00',
  },
];

function abrir(ruta: string, caja: object) {
  const api = apiDePrueba(
    ({ metodo, ruta: pedida }) => {
      const cuerpo =
        metodo === 'POST'
          ? pedida.endsWith('/enlace')
            ? { codigo_enlace: '7-K7QX-ABCD', vence_en: '2026-12-31T16:00:00Z' }
            : pedida.endsWith('/traspaso-forzado')
              ? { series_congeladas: ['B002'], series_nuevas: ['B003'] }
              : undefined
          : pedida === '/v1/equipos'
            ? { datos: [caja], siguiente_cursor: null }
            : pedida === '/v1/equipos-salon'
              ? { datos: DEL_SALON, siguiente_cursor: null }
              : pedida === '/v1/equipos/1'
                ? caja
                : undefined;
      return cuerpo === undefined ? undefined : new Response(JSON.stringify(cuerpo));
    },
    { sesion: { ...SESION, capacidades: ['dispositivo.registrar'], capacidades_de_empresa: [] } },
  );
  const enrutador = createMemoryRouter(RUTAS_DEL_PANEL, { initialEntries: [ruta] });
  render(
    <Panel
      api={{ cliente: api.cliente, listas: RUTAS_LISTAS }}
      almacen={api.almacen}
      enrutador={enrutador}
    />,
  );
  const enviadas = () => api.peticiones.filter(({ metodo }) => metodo === 'POST');
  return { enviadas, enrutador, usuario: userEvent.setup() };
}

const panel = () => within(screen.getByRole('dialog'));

describe('equipos de caja', () => {
  it('la sección es de quien puede activar equipos', () => {
    expect(permite(new Set(['dispositivo.registrar']), 'configuracion.equipos', new Set())).toBe(
      true,
    );
    expect(permite(new Set(['configuracion.editar']), 'configuracion.equipos')).toBe(false);
  });

  it('la lista dice qué equipo y qué series tiene cada caja, y abre su ficha', async () => {
    const { usuario, enrutador } = abrir('/configuracion/equipos', CON_EQUIPO);
    expect(await screen.findByText('Tableta de la barra')).toBeTruthy();
    expect(screen.getByText('B002, F002')).toBeTruthy();
    await usuario.click(screen.getByText('Tableta de la barra'));
    await waitFor(() => {
      expect(enrutador.state.location.pathname).toBe('/configuracion/equipos/1');
    });
  });

  it('crea el código y lo muestra una vez', async () => {
    const { usuario, enviadas } = abrir('/configuracion/equipos/1', SIN_EQUIPO);
    await usuario.click(await screen.findByRole('button', { name: 'Activar equipo' }));
    await usuario.click(panel().getByRole('button', { name: 'Crear código' }));
    expect(await panel().findByDisplayValue('7-K7QX-ABCD')).toBeTruthy();
    expect(enviadas().map(({ ruta }) => ruta)).toEqual(['/v1/cajas/1/enlace']);
    await usuario.click(panel().getByRole('button', { name: 'Listo' }));
    expect(screen.queryByDisplayValue('7-K7QX-ABCD')).toBeNull();
  });

  it('muestra las series, las retiradas, el historial y el reloj desfasado', async () => {
    abrir('/configuracion/equipos/1', CON_EQUIPO);
    expect(await screen.findByText('Último número: 41')).toBeTruthy();
    expect(screen.getByText('Sin usar')).toBeTruthy();
    expect(screen.getByRole('heading', { name: 'Series retiradas' })).toBeTruthy();
    expect(screen.getByText('Laptop antigua')).toBeTruthy();
    expect(screen.getByText(/corrige la hora del equipo/)).toBeTruthy();
    expect(tieneTextoInterno(textoVisible(document))).toBeNull();
  });

  it('revoca solo con un motivo claro', async () => {
    const { usuario, enviadas } = abrir('/configuracion/equipos/1', CON_EQUIPO);
    await usuario.click(await screen.findByRole('button', { name: 'Revocar equipo' }));
    const revocar = panel().getByRole('button', { name: 'Revocar' });
    await usuario.type(panel().getByLabelText('Motivo'), 'Robo');
    expect(revocar.getAttribute('aria-disabled')).toBe('true');
    await usuario.type(panel().getByLabelText('Motivo'), ' de la tableta');
    await usuario.click(revocar);
    await waitFor(() => {
      expect(enviadas()).toMatchObject([
        { ruta: '/v1/cajas/1/traspaso-forzado', cuerpo: { motivo: 'Robo de la tableta' } },
      ]);
    });
  });

  it('activa la tableta de cocina con un código', async () => {
    const { usuario, enviadas } = abrir('/configuracion/equipos', CON_EQUIPO);
    expect(await screen.findByText('Tableta de Memo')).toBeTruthy();
    expect(screen.getByText(/Corrige su hora/)).toBeTruthy();
    await usuario.click(screen.getByRole('button', { name: 'Activar equipo' }));
    expect(panel().getByRole('button', { name: 'Crear código' }).ariaDisabled).toBe('true');
    await usuario.click(panel().getByRole('button', { name: /^Local/ }));
    await usuario.click(screen.getByRole('option', { name: SESION.locales[0]?.nombre ?? '' }));
    await usuario.click(panel().getByRole('button', { name: /^Lo usará/ }));
    await usuario.click(screen.getByRole('option', { name: 'Cocina o barra' }));
    await usuario.click(panel().getByRole('button', { name: 'Crear código' }));
    expect(await panel().findByDisplayValue('7-K7QX-ABCD')).toBeTruthy();
    expect(enviadas()).toMatchObject([
      { ruta: '/v1/equipos-salon/enlace', cuerpo: { local_id: 1, modo: 'cocina' } },
    ]);
    expect(tieneTextoInterno(textoVisible(document))).toBeNull();
  });

  it('retira la tableta de un mozo con motivo', async () => {
    const { usuario, enviadas } = abrir('/configuracion/equipos', CON_EQUIPO);
    await screen.findByText('Tableta de Memo');
    await usuario.click(screen.getByRole('button', { name: /Retirar/ }));
    await usuario.type(panel().getByLabelText('Motivo'), 'Se rompió la pantalla');
    await usuario.click(panel().getByRole('button', { name: 'Retirar' }));
    await waitFor(() => {
      expect(enviadas()).toMatchObject([
        {
          ruta: `/v1/equipos-salon/${DEL_SALON[0]?.id ?? ''}/retiro`,
          cuerpo: { motivo: 'Se rompió la pantalla' },
        },
      ]);
    });
  });
});
