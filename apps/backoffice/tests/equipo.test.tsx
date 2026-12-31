import { irAlSitio } from '@panel/acceso/sitio';
import { crearAlmacenDeToken } from '@panel/acceso/token';
import { Panel } from '@panel/Panel';
import { fireEvent, cleanup, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createMemoryRouter } from 'react-router';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { comoEquipo, crearClienteDelEquipo } from '../src/api';
import { LISTAS } from '../src/listas';
import { RUTAS_DEL_EQUIPO } from '../src/rutas';
import { comoRuta, type Documento } from '../src/sitio/documento';

vi.mock('@panel/acceso/sitio', async (original) => ({
  ...(await original<typeof import('@panel/acceso/sitio')>()),
  irAlSitio: vi.fn(),
}));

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

const EMPRESA = {
  id: 5,
  ruc: '20555555555',
  razon_social: 'Cevichería El Puerto S.A.C.',
  nombre_comercial: 'El Puerto',
  plan: 'local',
  estado_suscripcion: 'prueba',
  mensualidad_cent: null,
  firmada_en: null,
  creado_en: '2026-12-31T10:00:00Z',
  locales: 1,
  ultimo_dia: '2026-12-30',
};

const FICHA_DE_EMPRESA = {
  ...EMPRESA,
  locales_detalle: [
    { id: 1, nombre: 'Centro', direccion: 'Av. 1', activo: true, ultimo_dia: '2026-12-30' },
  ],
  administrador: { nombre: 'Eva', correo: 'eva@ejemplo.com', ya_entro: false },
  cambios: [],
  ia: { costo_mc: 500, tope_mc: 1500000, respuestas: 1 },
  permite_guardar: true,
};

const DEL_MES = {
  locales_activos: 4,
  ingreso_mensual_cent: 19900,
  empresas_sin_mensualidad: 1,
  locales_que_se_fueron: 0,
  dias_de_puesta_en_marcha: null,
  locales_con_costeo: 2,
  comprobantes_rechazados: 3,
};

const IA = {
  clave_guardada_en: null,
  clave_sirve: false,
  modelo: { modelo: 'gpt-6-luna' },
  topes: [{ plan: 'local', tope_mc: 1500000 }],
  empresas: [],
};

const ENLACE = {
  direccion: 'https://panel.test/crear-contrasena#abc',
  vence_en_horas: 48,
  por_correo: false,
};

const SIN_CORREO = { conexion: null, mi_correo: 'ana@cartacloud.test', detenidos: 0 };
let correo: Record<string, unknown> = SIN_CORREO;

const RESUMEN = {
  cifras: { total: 6, sin_contactar: 1, por_contactar: 2, con_demo: 1, cierre_bp: 6667 },
  origenes: [{ valor: 'panel', cuantos: 6 }],
  planes: [{ valor: 'Local', cuantos: 4 }],
};

const PERSONA = {
  id: 1,
  nombre: 'Ana Torres',
  correo: 'ana@cartacloud.test',
  segundo_factor: true,
  exige_segundo_factor: true,
};
let persona = PERSONA;

interface Pedido {
  metodo: string;
  ruta: string;
  cuerpo: Record<string, unknown> | null;
  consulta?: string;
}
let pedidos: Pedido[] = [];

beforeEach(() => {
  pedidos = [];
  persona = PERSONA;
  correo = SIN_CORREO;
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
    const consulta = direccion.split('?')[1];
    pedidos.push({ metodo, ruta, cuerpo, ...(consulta === undefined ? {} : { consulta }) });
    if (metodo === 'PATCH' && ruta.endsWith('/sitio/7'))
      guardada = { ...guardada, ...cuerpo, estado: 'con_cambios' };
    if (ruta.endsWith('/estado')) guardada = { ...guardada, estado: 'publicado' };
    const respuestas: Record<string, unknown> = {
      '/v1/backoffice/sesion': persona,
      '/v1/backoffice/sesion/segundo-factor': { secreto: 'ABC', direccion: 'otpauth://totp/x' },
      '/v1/backoffice/empresas': metodo === 'POST' ? ENLACE : { datos: [EMPRESA] },
      '/v1/backoffice/empresas/5': FICHA_DE_EMPRESA,
      '/v1/backoffice/empresas/5/suscripcion': FICHA_DE_EMPRESA,
      '/v1/backoffice/numeros': { actual: DEL_MES, anterior: DEL_MES },
      '/v1/backoffice/ia': IA,
      '/v1/backoffice/ia/clave': {},
      '/v1/backoffice/alertas': { datos: [] },
      '/v1/backoffice/feriados': { datos: [{ fecha: '2027-01-01', nombre: 'Año Nuevo' }] },
      '/v1/backoffice/equipo': {
        datos: [{ ...PERSONA, estado: 'activa', suspendido_motivo: null, es_propia: true }],
      },
      '/v1/backoffice/prospectos': { datos: [INTERESADO], siguiente_cursor: null },
      '/v1/backoffice/prospectos/3': INTERESADO,
      '/v1/backoffice/prospectos/resumen': RESUMEN,
      '/v1/backoffice/prospectos/descarga': {},
      '/v1/backoffice/prospectos/tablero': {
        etapas: ['nuevo', 'contactado', 'demo', 'cliente', 'perdido'].map((estado) => ({
          estado,
          total: estado === 'nuevo' ? 40 : 0,
          datos: estado === 'nuevo' ? [INTERESADO] : [],
        })),
      },
      '/v1/backoffice/correo': correo,
      '/v1/backoffice/correo/envios': { datos: [], siguiente_cursor: null },
      '/v1/backoffice/correo/conexion': {},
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

function abrir(ruta: string, conSesion = true) {
  const almacen = crearAlmacenDeToken(sessionStorage);
  if (conSesion) almacen.guardar('de-prueba');
  else almacen.olvidar();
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
  abrir('/interesados?ver=lista');
  expect(await screen.findByText('Rosa Quispe')).toBeTruthy();
  expect(screen.getByText('El Sabor')).toBeTruthy();
});

it('muestra las cifras y el tablero por etapa', async () => {
  abrir('/interesados');
  const nuevos = await screen.findByRole('region', { name: 'Nuevo' });
  expect(within(nuevos).getByRole('link', { name: 'El Sabor' })).toBeTruthy();
  expect(within(nuevos).getByRole('link', { name: 'Ver los 40' }).getAttribute('href')).toContain(
    'ver=lista&estado=nuevo',
  );
  expect(screen.getByText(/66[.,]67/)).toBeTruthy();
});

it('no mueve a perdido sin el motivo', async () => {
  abrir('/interesados');
  await userEvent.click(
    await screen.findByRole('button', { name: 'Mover o anotar a Rosa Quispe' }),
  );
  await userEvent.click(screen.getByRole('button', { name: /^Etapa/ }));
  await userEvent.click(screen.getByRole('option', { name: 'Perdido' }));
  await userEvent.click(screen.getByRole('button', { name: 'Guardar' }));
  expect(ultimo('PATCH')).toBeUndefined();
  await userEvent.click(screen.getByRole('button', { name: /^Por qué se perdió/ }));
  await userEvent.click(screen.getByRole('option', { name: 'Le pareció caro' }));
  await userEvent.click(screen.getByRole('button', { name: 'Guardar' }));
  await waitFor(() => {
    expect(ultimo('PATCH')?.cuerpo).toMatchObject({ estado: 'perdido', motivo_perdida: 'precio' });
  });
});

async function arrastrar(hasta: string, tecla?: string) {
  const caja = (izquierda: number) => new DOMRect(izquierda, 0, 100, 400);
  const destino = await screen.findByRole('region', { name: hasta });
  const tablero = destino.parentElement;
  if (tablero === null) throw new Error('Falta el tablero');
  tablero.getBoundingClientRect = () => new DOMRect(0, 0, 500, 400);
  [...tablero.children].forEach((columna, lugar) => {
    columna.getBoundingClientRect = () => caja(lugar * 100);
  });
  const x = [...tablero.children].indexOf(destino) * 100 + 50;
  const tarjeta = within(tablero).getByRole('listitem');
  fireEvent.pointerDown(tarjeta, { button: 0, pointerId: 1, clientX: 50, clientY: 50 });
  fireEvent.pointerMove(window, { pointerId: 1, clientX: x, clientY: 90 });
  if (tecla !== undefined) fireEvent.keyDown(window, { key: tecla });
  fireEvent.pointerUp(window, { pointerId: 1, clientX: x, clientY: 90 });
}

it('al arrastrar una tarjeta a otra columna cambia su etapa', async () => {
  abrir('/interesados');
  await arrastrar('Contactado');
  const columna = screen.getByRole('region', { name: 'Contactado' });
  expect(within(columna).getByRole('link', { name: 'El Sabor' })).toBeTruthy();
  expect(await screen.findByText('Rosa Quispe pasó a Contactado')).toBeTruthy();
  expect(ultimo('PATCH')).toMatchObject({ cuerpo: { estado: 'contactado' } });
  expect(document.querySelector('.arrastrada')).toBeNull();
});

it('al arrastrar a Perdido pide el motivo antes de guardar', async () => {
  abrir('/interesados');
  await arrastrar('Perdido');
  expect(await screen.findByRole('button', { name: /^Por qué se perdió/ })).toBeTruthy();
  expect(ultimo('PATCH')).toBeUndefined();
});

it('Escape o soltar en la misma columna no cambia nada', async () => {
  abrir('/interesados');
  await arrastrar('Cliente', 'Escape');
  await arrastrar('Nuevo');
  expect(ultimo('PATCH')).toBeUndefined();
  expect(document.querySelector('.arrastrada')).toBeNull();
});

it('si no se pudo mover, la tarjeta vuelve a su columna', async () => {
  const responder = globalThis.fetch;
  vi.stubGlobal('fetch', (...datos: Parameters<typeof fetch>) =>
    datos[1]?.method === 'PATCH'
      ? Promise.resolve(Response.json({}, { status: 500 }))
      : responder(...datos),
  );
  abrir('/interesados');
  await arrastrar('Con demo');
  expect(await screen.findByText(/No se pudo mover a Rosa Quispe/)).toBeTruthy();
  const nuevos = screen.getByRole('region', { name: 'Nuevo' });
  expect(within(nuevos).getByRole('link', { name: 'El Sabor' })).toBeTruthy();
});

it('los filtros y el buscador llegan al servidor y a la descarga', async () => {
  URL.createObjectURL = () => 'blob:prueba';
  URL.revokeObjectURL = () => undefined;
  const filtros = {
    estado: 'nuevo',
    origen: 'panel',
    plan: 'Local',
    locales: '1',
    por_contactar: 'si',
    desde: '2026-01-01',
    contacto_hasta: '2026-12-31',
  };
  abrir(`/interesados?ver=lista&${new URLSearchParams(filtros).toString()}`);
  await userEvent.type(await screen.findByLabelText('Buscar en Interesados'), 'rosa');
  await waitFor(() => {
    const consulta = new URLSearchParams(
      pedidos.findLast(({ ruta }) => ruta === '/v1/backoffice/prospectos')?.consulta,
    );
    expect(Object.fromEntries(consulta)).toMatchObject({ ...filtros, q: 'rosa' });
  });
  await userEvent.click(screen.getByRole('button', { name: 'Descargar' }));
  await waitFor(() => {
    expect(ultimo('POST')).toMatchObject({
      ruta: '/v1/backoffice/prospectos/descarga',
      cuerpo: { ...filtros, q: 'rosa' },
    });
  });
});

it('filtra los restaurantes en el servidor', async () => {
  abrir('/restaurantes?plan=local&sin_facturar=si&desde=2026-01-01');
  expect(await screen.findByText('El Puerto')).toBeTruthy();
  const consulta = pedidos.find(({ ruta }) => ruta === '/v1/backoffice/empresas')?.consulta;
  expect(consulta).toBe('plan=local&sin_facturar=si&desde=2026-01-01');
});

it('conecta el correo sin dejar la clave en la pantalla', async () => {
  abrir('/correo');
  expect(await screen.findByText('Apagado: no sale ningún correo')).toBeTruthy();
  await userEvent.click(screen.getByRole('button', { name: 'Conectar' }));
  const clave = screen.getByLabelText('Clave API');
  expect(clave.getAttribute('type')).toBe('password');
  await userEvent.type(clave, 'clave-ficticia');
  await userEvent.type(screen.getByLabelText('Correo que envía'), 'hola@ejemplo.com');
  await userEvent.type(screen.getByLabelText('Nombre que verán'), 'CartaCloud');
  await userEvent.click(screen.getByRole('button', { name: 'Probar y guardar' }));
  await waitFor(() => {
    expect(ultimo('POST')).toMatchObject({
      ruta: '/v1/backoffice/correo/conexion',
      cuerpo: {
        modo: 'api',
        secreto: 'clave-ficticia',
        remitente: 'hola@ejemplo.com',
        nombre: 'CartaCloud',
        correo_de_prueba: 'ana@cartacloud.test',
      },
    });
  });
  await waitFor(() => {
    expect(screen.queryByLabelText('Clave API')).toBeNull();
  });
  expect(document.body.innerHTML).not.toContain('clave-ficticia');
});

it('conserva la contraseña SMTP guardada y avisa si los correos no salen', async () => {
  correo = {
    ...SIN_CORREO,
    detenidos: 2,
    conexion: {
      modo: 'smtp',
      remitente: 'hola@ejemplo.com',
      nombre: 'CartaCloud',
      usuario: 'cuenta@ejemplo.com',
      puerto: 2525,
      guardada_en: '2026-12-31T10:00:00Z',
      sirve: true,
    },
  };
  abrir('/correo');
  expect(await screen.findByText(/2 correos esperan/)).toBeTruthy();
  await userEvent.click(screen.getByRole('button', { name: 'Cambiar' }));
  await userEvent.click(screen.getByRole('button', { name: 'Probar y guardar' }));
  await waitFor(() => {
    expect(ultimo('POST')?.cuerpo).toMatchObject({ modo: 'smtp', puerto: 2525 });
  });
  expect(ultimo('POST')?.cuerpo).not.toHaveProperty('secreto');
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

it('sin los dos pasos no deja ver nada más', async () => {
  persona = { ...PERSONA, segundo_factor: false };
  abrir('/restaurantes');
  await userEvent.click(await screen.findByRole('button', { name: 'Activar los dos pasos' }));
  expect(await screen.findByLabelText('Código de 6 cifras')).toBeTruthy();
  expect(pedidos.some(({ ruta }) => ruta.endsWith('/empresas'))).toBe(false);
});

it('da de alta un restaurante y muestra el enlace una vez', async () => {
  abrir('/restaurantes');
  expect(await screen.findByText('El Puerto')).toBeTruthy();
  await userEvent.click(screen.getByRole('button', { name: 'Nuevo restaurante' }));
  await userEvent.type(screen.getByLabelText('RUC'), '20555555555');
  await userEvent.type(screen.getByLabelText('Razón social'), 'El Puerto');
  await userEvent.type(screen.getByLabelText('Nombre del administrador'), 'Eva');
  await userEvent.type(screen.getByLabelText('Correo del administrador'), 'eva@ejemplo.com');
  await userEvent.click(screen.getByRole('button', { name: 'Crear restaurante' }));
  expect(await screen.findByDisplayValue(ENLACE.direccion)).toBeTruthy();
  expect(ultimo('POST')?.cuerpo).toMatchObject({
    ruc: '20555555555',
    plan: 'local',
    estado_suscripcion: 'prueba',
    correo: 'eva@ejemplo.com',
  });
});

it('no cambia la suscripción sin motivo', async () => {
  abrir('/restaurantes/5');
  await userEvent.click(await screen.findByRole('button', { name: 'Cambiar suscripción' }));
  await userEvent.type(screen.getByLabelText('Mensualidad acordada'), '199');
  await userEvent.click(screen.getByRole('button', { name: 'Guardar' }));
  expect(ultimo('POST')).toBeUndefined();
  await userEvent.type(screen.getByLabelText('Motivo'), 'Precio acordado');
  await userEvent.click(screen.getByRole('button', { name: 'Guardar' }));
  await waitFor(() => {
    expect(ultimo('POST')).toMatchObject({
      ruta: '/v1/backoffice/empresas/5/suscripcion',
      cuerpo: { mensualidad_cent: 19900, motivo: 'Precio acordado' },
    });
  });
});

it('escribe la clave en un campo oculto y no la deja en la pantalla', async () => {
  abrir('/inteligencia');
  await userEvent.click(await screen.findByRole('button', { name: 'Escribir la clave' }));
  const campo = screen.getByLabelText('Clave');
  expect(campo.getAttribute('type')).toBe('password');
  await userEvent.type(campo, 'clave-ficticia');
  await userEvent.click(screen.getByRole('button', { name: 'Probar y guardar' }));
  await waitFor(() => {
    expect(screen.queryByLabelText('Clave')).toBeNull();
  });
  expect(document.body.innerHTML).not.toContain('clave-ficticia');
});

it.each([
  ['/numeros', 'S/ 199.00'],
  ['/alertas', 'Ningún local dejó de facturar'],
  ['/feriados', 'Año Nuevo'],
  ['/equipo', 'Activos'],
])('abre %s', async (ruta, texto) => {
  abrir(ruta);
  expect((await screen.findAllByText(texto)).length).toBeGreaterThan(0);
});

it('el menú se contrae, conserva sus nombres y recuerda la elección', async () => {
  localStorage.removeItem('cartacloud.menu');
  abrir('/interesados');
  await userEvent.click(await screen.findByRole('button', { name: 'Contraer el menú' }));
  expect(screen.getByRole('button', { name: 'Expandir el menú' })).toBeTruthy();
  expect(screen.getByRole('link', { name: 'Restaurantes' })).toBeTruthy();
  cleanup();
  abrir('/interesados');
  await userEvent.click(await screen.findByRole('button', { name: 'Expandir el menú' }));
  expect(screen.getByRole('button', { name: 'Contraer el menú' })).toBeTruthy();
  localStorage.removeItem('cartacloud.menu');
});

it('sin sesión, la entrada pide el correo y otra dirección lleva a la página de venta', async () => {
  abrir('/', false);
  expect(await screen.findByLabelText('Correo')).toBeTruthy();
  expect(irAlSitio).not.toHaveBeenCalled();
  cleanup();
  abrir('/equipo', false);
  await waitFor(() => {
    expect(irAlSitio).toHaveBeenCalled();
  });
  expect(pedidos).toEqual([]);
});
