import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createMemoryRouter } from 'react-router';
import { describe, expect, it } from 'vitest';
import { permite } from '../src/acceso/pantallasPermitidas';
import { RUTAS_LISTAS } from '../src/api/rutas';
import { estadoDelNodo, resultadoDe, type LocalConNodo, type Prueba } from '../src/nodo/tipos';
import { Panel } from '../src/Panel';
import { RUTAS_DEL_PANEL } from '../src/rutas';
import { SESION } from './accesoDePrueba';
import { apiDePrueba } from './ejemplos';
import { textoVisible, tieneTextoInterno } from './textoVisible';

const SIN_NODO: LocalConNodo = { local_id: 1, local: 'Centro', codigo_vence_en: null, nodo: null };
const NODO = {
  id: '0d9c5bb1-3f0e-4c55-a3a8-6f3f7f0f9a10',
  version: '0.1.0',
  encendido: true,
  ip_local: '192.168.1.20',
  registrado_en: '2026-12-30T15:00:00+00:00',
  ultimo_contacto: '2026-12-31T15:00:00+00:00',
  impresoras: [
    { id: 7, nombre: 'Cocina caliente', estado: 'sin_papel' as const },
    { id: 8, nombre: 'Barra', estado: 'lista' as const },
  ],
  impresoras_del_sistema: ['EPSON TM-T20'],
};
const CON_NODO: LocalConNodo = { ...SIN_NODO, nodo: NODO };
const APAGADO: LocalConNodo = { ...SIN_NODO, nodo: { ...NODO, encendido: false } };

const ESTADO_AL_CREAR = 201;

function abrir(
  ruta: string,
  local: LocalConNodo,
  { prueba = 'impreso', capacidades = ['dispositivo.registrar', 'configuracion.editar'] } = {},
) {
  const orden = { orden_id: 'o1', detalle: null, pedida_en: '2026-12-31T15:00:00+00:00' };
  const api = apiDePrueba(
    ({ metodo, ruta: pedida }) => {
      const cuerpo =
        metodo === 'POST'
          ? pedida.endsWith('/enlace')
            ? { codigo_enlace: '7-K7QX-ABCD', vence_en: '2026-12-31T16:00:00Z' }
            : pedida.endsWith('/prueba')
              ? { ...orden, estado: 'pendiente' }
              : pedida.endsWith('/retiro')
                ? {}
                : undefined
          : pedida === '/v1/nodos'
            ? { datos: [local], siguiente_cursor: null }
            : pedida.endsWith('/prueba')
              ? { prueba: { ...orden, estado: prueba } }
              : undefined;
      return cuerpo === undefined
        ? undefined
        : new Response(JSON.stringify(cuerpo), {
            status: metodo === 'POST' ? ESTADO_AL_CREAR : 200,
          });
    },
    { sesion: { ...SESION, capacidades, capacidades_de_empresa: [] } },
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

const FICHA = '/configuracion/programa-local/1';
const panel = () => within(screen.getByRole('dialog'));

describe('programa del local', () => {
  it('la sección es de quien puede activar equipos', () => {
    const seccion = 'configuracion.programa-local';
    expect(permite(new Set(['dispositivo.registrar']), seccion, new Set())).toBe(true);
    expect(permite(new Set(['configuracion.editar']), seccion)).toBe(false);
  });

  it('dice en qué estado está cada programa y qué pasó con la prueba', () => {
    expect([SIN_NODO, CON_NODO, APAGADO].map(estadoDelNodo)).toEqual([
      'Sin activar',
      'Encendido',
      'Apagado',
    ]);
    const prueba: Prueba = { orden_id: 'o1', estado: 'error', detalle: 'No tiene papel.' };
    expect(resultadoDe(prueba)).toBe('No tiene papel.');
    expect(resultadoDe({ ...prueba, estado: 'sin_respuesta' })).toMatch(/no respondió/);
  });

  it('la lista muestra cada local y abre su ficha', async () => {
    const { usuario, enrutador } = abrir('/configuracion/programa-local', CON_NODO);
    await usuario.click(await screen.findByText('Encendido'));
    await waitFor(() => {
      expect(enrutador.state.location.pathname).toBe(FICHA);
    });
  });

  it('crea el código y lo muestra una vez', async () => {
    const { usuario, enviadas } = abrir(FICHA, SIN_NODO);
    await usuario.click(await screen.findByRole('button', { name: 'Activar programa' }));
    await usuario.click(panel().getByRole('button', { name: 'Crear código' }));
    expect(await panel().findByDisplayValue('7-K7QX-ABCD')).toBeTruthy();
    expect(enviadas()).toMatchObject([{ ruta: '/v1/nodos/enlace', cuerpo: { local_id: 1 } }]);
    await usuario.click(panel().getByRole('button', { name: 'Listo' }));
    expect(screen.queryByDisplayValue('7-K7QX-ABCD')).toBeNull();
  });

  it('muestra cómo está cada impresora y prueba la elegida', async () => {
    const { usuario, enviadas } = abrir(FICHA, CON_NODO);
    expect(await screen.findByText('Sin papel')).toBeTruthy();
    expect(screen.getByText('EPSON TM-T20')).toBeTruthy();
    expect(tieneTextoInterno(textoVisible(document))).toBeNull();
    await usuario.click(screen.getByRole('button', { name: 'Probar Barra' }));
    expect(await screen.findByText('Enviando la prueba', { selector: 'small' })).toBeTruthy();
    expect(await screen.findByText('La prueba salió', undefined, { timeout: 5_000 })).toBeTruthy();
    expect(enviadas().map(({ ruta }) => ruta)).toEqual(['/v1/impresoras/8/prueba']);
  }, 10_000);

  it('apagado no deja probar', async () => {
    abrir(FICHA, APAGADO);
    const boton = await screen.findByRole('button', { name: 'Probar Barra' });
    expect(boton.getAttribute('aria-disabled')).toBe('true');
    expect(screen.queryByText('Sin papel')).toBeNull();
  });

  it('sin permiso para configurar no ofrece la prueba', async () => {
    abrir(FICHA, CON_NODO, { capacidades: ['dispositivo.registrar'] });
    expect(await screen.findByText('Barra')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Probar Barra' })).toBeNull();
  });

  it('retira solo con un motivo claro', async () => {
    const { usuario, enviadas } = abrir(FICHA, CON_NODO);
    await usuario.click(await screen.findByRole('button', { name: 'Retirar programa' }));
    const retirar = panel().getByRole('button', { name: 'Retirar' });
    await usuario.type(panel().getByLabelText('Motivo'), 'Cambio');
    expect(retirar.getAttribute('aria-disabled')).toBe('true');
    await usuario.type(panel().getByLabelText('Motivo'), ' de computadora');
    await usuario.click(retirar);
    await waitFor(() => {
      expect(enviadas()).toMatchObject([
        { ruta: `/v1/nodos/${NODO.id}/retiro`, cuerpo: { motivo: 'Cambio de computadora' } },
      ]);
    });
  });
});
