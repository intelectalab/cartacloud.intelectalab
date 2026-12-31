import { crearAlmacenDeToken } from '@panel/acceso/token';
import type { NombreDeRuta } from '@panel/api/rutas';
import { Panel } from '@panel/Panel';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createMemoryRouter } from 'react-router';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { comoEquipo, crearClienteDelEquipo } from '../src/api';
import { RUTAS_DEL_EQUIPO } from '../src/rutas';
import { comoRuta, type Documento } from '../src/sitio/documento';

const LISTAS: ReadonlySet<NombreDeRuta> = new Set(['sesion', 'prospectos', 'sitio']);

const PAGINA: Documento = {
  id: 7,
  tipo: 'pagina',
  ruta: '/precios',
  titulo: 'Precios',
  estado: 'publicado',
  publicado_en: '2026-12-31T10:00:00Z',
  cambiado_en: '2026-12-31T10:00:00Z',
  contenido: {
    descripcion: 'Planes',
    secciones: [
      { tipo: 'texto', titulo: 'Primera', cuerpo: null },
      { tipo: 'texto', titulo: 'Segunda', cuerpo: null },
    ],
  },
  historial: [],
};

const INTERESADO = {
  id: 3,
  nombre: 'Rosa Quispe',
  telefono: '987654321',
  correo: null,
  local_nombre: 'El Sabor',
  locales: '2-4',
  tipo_negocio: null,
  sistema_actual: null,
  plan_interes: 'Local',
  mensaje: null,
  origen: 'panel',
  pagina_origen: '/precios',
  consentimiento_marketing: false,
  estado: 'nuevo',
  motivo_perdida: null,
  proximo_contacto: null,
  creado_en: '2026-12-31T10:00:00Z',
  notas: [],
};

interface Pedido {
  metodo: string;
  ruta: string;
  cuerpo: Record<string, unknown> | null;
}
let pedidos: Pedido[] = [];

beforeEach(() => {
  pedidos = [];
  vi.stubGlobal(
    'ResizeObserver',
    class {
      observe = () => undefined;
      disconnect = () => undefined;
    },
  );
  let guardada = PAGINA;
  vi.stubGlobal('fetch', (direccion: string, opciones: RequestInit) => {
    const ruta = direccion.split('?')[0] ?? '';
    const cuerpo =
      typeof opciones.body === 'string'
        ? (JSON.parse(opciones.body) as Record<string, unknown>)
        : null;
    const metodo = opciones.method ?? 'GET';
    pedidos.push({ metodo, ruta, cuerpo });
    if (metodo === 'PATCH' && ruta.endsWith('/sitio/7'))
      guardada = { ...guardada, ...cuerpo, estado: 'con_cambios' };
    if (ruta.endsWith('/estado')) guardada = { ...guardada, estado: 'publicado' };
    const respuestas: Record<string, unknown> = {
      '/v1/backoffice/sesion': { id: 1, nombre: 'Ana Torres', correo: 'ana@cartacloud.test' },
      '/v1/backoffice/prospectos': { datos: [INTERESADO], siguiente_cursor: null },
      '/v1/backoffice/prospectos/3': INTERESADO,
      '/v1/backoffice/sitio': { datos: [PAGINA] },
      '/v1/backoffice/sitio/7': guardada,
      '/v1/backoffice/sitio/7/estado': guardada,
    };
    return Promise.resolve(
      Response.json(respuestas[ruta], { status: ruta in respuestas ? 200 : 404 }),
    );
  });
});

afterEach(() => {
  vi.unstubAllGlobals();
});

function abrir(ruta: string) {
  const almacen = crearAlmacenDeToken(sessionStorage);
  almacen.guardar('de-prueba');
  render(
    <Panel
      api={{ cliente: crearClienteDelEquipo(almacen), listas: LISTAS }}
      almacen={almacen}
      enrutador={createMemoryRouter(RUTAS_DEL_EQUIPO, { initialEntries: [ruta] })}
    />,
  );
}

const ultimo = (metodo: string) => pedidos.findLast((pedido) => pedido.metodo === metodo);

it('todo lo del equipo va por su propia puerta', () => {
  expect(comoEquipo('/v1/sesion/cierre')).toBe('/v1/backoffice/sesion/cierre');
  expect(comoEquipo('/v1/sitio?x=1')).toBe('/v1/backoffice/sitio?x=1');
});

it('arma la dirección con el título', () => {
  expect(comoRuta('¿Cuánto cuesta un pollo a la brasa?')).toBe(
    '/cuanto-cuesta-un-pollo-a-la-brasa',
  );
});

it('muestra a los interesados y abre su ficha', async () => {
  abrir('/interesados');
  expect(await screen.findByText('Rosa Quispe')).toBeTruthy();
  expect(screen.getByText('El Sabor')).toBeTruthy();
});

it('guarda el seguimiento de un interesado', async () => {
  abrir('/interesados/3');
  await userEvent.click(await screen.findByRole('button', { name: 'Dar seguimiento' }));
  await userEvent.type(screen.getByLabelText('Nota'), 'Pidió demo el lunes');
  await userEvent.click(screen.getByRole('button', { name: 'Guardar' }));
  await waitFor(() => {
    expect(ultimo('PATCH')).toMatchObject({
      ruta: '/v1/backoffice/prospectos/3',
      cuerpo: { estado: 'nuevo', nota: 'Pidió demo el lunes' },
    });
  });
});

it('edita una sección, la ordena y publica después de guardar', async () => {
  abrir('/sitio/7');
  await userEvent.click(await screen.findByRole('button', { name: /^Primera/ }));
  const seccion = document.querySelector<HTMLElement>('.editable-cuerpo');
  if (seccion === null) throw new Error('No se abrió la sección');
  const titulo = within(seccion).getByLabelText('Título');
  await userEvent.clear(titulo);
  await userEvent.type(titulo, 'Nueva');
  await userEvent.click(screen.getByRole('button', { name: 'Bajar Nueva' }));
  await userEvent.click(screen.getByRole('button', { name: 'Publicar' }));
  await waitFor(() => {
    expect(ultimo('POST')).toEqual({
      metodo: 'POST',
      ruta: '/v1/backoffice/sitio/7/estado',
      cuerpo: { accion: 'publicar' },
    });
  });
  const { secciones } = ultimo('PATCH')?.cuerpo?.['contenido'] as {
    secciones: { titulo: string }[];
  };
  expect(secciones.map((una) => una.titulo)).toEqual(['Segunda', 'Nueva']);
  expect(await screen.findByText('Publicado en el sitio')).toBeTruthy();
});

it('agrega y quita secciones', async () => {
  abrir('/sitio/7');
  await userEvent.click(await screen.findByRole('button', { name: 'Agregar sección' }));
  await userEvent.click(screen.getByRole('button', { name: /^Preguntas/ }));
  await userEvent.click(screen.getByRole('button', { name: 'Quitar Primera' }));
  await userEvent.click(screen.getByRole('button', { name: 'Guardar borrador' }));
  await waitFor(() => {
    const { secciones } = ultimo('PATCH')?.cuerpo?.['contenido'] as {
      secciones: { tipo: string }[];
    };
    expect(secciones.map(({ tipo }) => tipo)).toEqual(['texto', 'preguntas']);
  });
});

it('si la cuenta no abre, deja entrar con otra', async () => {
  vi.stubGlobal('fetch', () => Promise.resolve(Response.json({}, { status: 500 })));
  abrir('/interesados');
  await userEvent.click(await screen.findByRole('button', { name: 'Usar otra cuenta' }));
  expect(await screen.findByLabelText('Correo')).toBeTruthy();
});
