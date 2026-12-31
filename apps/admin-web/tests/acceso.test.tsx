import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createMemoryRouter } from 'react-router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { permite } from '../src/acceso/pantallasPermitidas';
import { irAlSitio, paginaDeOrigen } from '../src/acceso/sitio';
import { RUTAS_LISTAS } from '../src/api/rutas';
import { Panel } from '../src/Panel';
import { RUTAS_DEL_PANEL } from '../src/rutas';
import { CODIGO, CREDENCIALES, SESION } from './accesoDePrueba';
import { apiDePrueba, type Peticion } from './ejemplos';

function abrir(
  ruta: string,
  {
    intervenir,
    ...sesion
  }: {
    intervenir?: (peticion: Peticion) => Response | undefined;
    sesion?: typeof SESION;
    conSesion?: boolean;
  } = {},
) {
  const api = apiDePrueba(intervenir, sesion);
  const enrutador = createMemoryRouter(RUTAS_DEL_PANEL, { initialEntries: [ruta] });
  render(
    <Panel
      api={{ cliente: api.cliente, listas: RUTAS_LISTAS }}
      almacen={api.almacen}
      enrutador={enrutador}
    />,
  );
  const enviadas = () => api.peticiones.filter(({ metodo }) => metodo !== 'GET');
  return { ...api, enrutador, enviadas, usuario: userEvent.setup() };
}

const boton = (name: string | RegExp) => screen.getByRole('button', { name });
const bloqueado = (elemento: HTMLElement) => elemento.getAttribute('aria-disabled') === 'true';

async function ingresar(usuario: ReturnType<typeof userEvent.setup>, contrasena: string) {
  const correo = await screen.findByLabelText('Correo');
  await usuario.clear(correo);
  await usuario.type(correo, CREDENCIALES.correo);
  await usuario.clear(screen.getByLabelText('Contraseña'));
  await usuario.type(screen.getByLabelText('Contraseña'), contrasena);
  await usuario.click(boton('Ingresar'));
}

vi.mock('../src/acceso/sitio', async (original) => ({
  ...(await original<typeof import('../src/acceso/sitio')>()),
  irAlSitio: vi.fn(),
}));

const errores = vi.spyOn(console, 'error');
beforeEach(() => {
  errores.mockClear();
  vi.mocked(irAlSitio).mockClear();
  localStorage.removeItem('cartacloud.desde');
});
afterEach(() => {
  expect(errores.mock.calls).toEqual([]);
});

describe('inicio de sesión', () => {
  it('avisa si falla, guarda el acceso solo en la pestaña y abre el inicio', async () => {
    const { usuario, enrutador } = abrir('/ingresar', { conSesion: false });
    await ingresar(usuario, 'equivocada');
    expect((await screen.findByRole('alert')).textContent).toContain('no coinciden');
    await ingresar(usuario, CREDENCIALES.contrasena);
    expect(await screen.findByRole('navigation', { name: 'Principal' })).toBeTruthy();
    expect(enrutador.state.location.pathname).toBe('/');
    expect(sessionStorage).toHaveLength(1);
    expect(JSON.stringify(localStorage)).not.toContain('token');
  });

  it('pide el código de seis cifras cuando hace falta', async () => {
    const { usuario, enviadas } = abrir('/ingresar', {
      conSesion: false,
      sesion: { ...SESION, segundo_factor: true },
    });
    await ingresar(usuario, CREDENCIALES.contrasena);
    const codigo = await screen.findByLabelText('Código de tu aplicación');
    expect(document.activeElement).toBe(codigo);
    expect(bloqueado(boton('Ingresar'))).toBe(true);
    await usuario.type(codigo, `${CODIGO}{Enter}`);
    expect(await screen.findByRole('navigation', { name: 'Principal' })).toBeTruthy();
    expect(enviadas().at(-1)?.cuerpo).toEqual({ ...CREDENCIALES, codigo: CODIGO });
  });

  it('dice cuánto esperar tras demasiados intentos', async () => {
    const { usuario } = abrir('/ingresar', {
      conSesion: false,
      intervenir: ({ metodo }) =>
        metodo === 'POST'
          ? new Response(JSON.stringify({ codigo: 'demasiados_intentos', title: 'x' }), {
              status: 429,
              headers: { 'Retry-After': '61' },
            })
          : undefined,
    });
    await ingresar(usuario, CREDENCIALES.contrasena);
    expect((await screen.findByRole('alert')).textContent).toContain('2 minutos');
  });

  it('vuelve al inicio de sesión si la sesión venció, en la misma dirección', async () => {
    const { enrutador, almacen } = abrir('/configuracion/usuarios', {
      intervenir: ({ ruta }) =>
        ruta === '/v1/usuarios'
          ? new Response(JSON.stringify({ codigo: 'no_autorizado', title: 'x' }), { status: 401 })
          : undefined,
    });
    expect(await screen.findByRole('heading', { name: 'Inicia sesión' })).toBeTruthy();
    expect(almacen.leer()).toBeNull();
    expect(enrutador.state.location.pathname).toBe('/configuracion/usuarios');
  });

  it.each(['/', '/ventas', '/configuracion/roles', '/no-existe'])(
    'sin sesión, %s lleva a la página de venta',
    async (ruta) => {
      const { peticiones } = abrir(ruta, { conSesion: false });
      await waitFor(() => {
        expect(irAlSitio).toHaveBeenCalled();
      });
      expect(paginaDeOrigen()).toBe('http://localhost:5193');
      expect(screen.queryByLabelText('Correo')).toBeNull();
      expect(peticiones).toEqual([]);
    },
  );

  it('si llegó desde la página de su restaurante, vuelve a ella', async () => {
    abrir('/ingresar?desde=12-abcdefghjkmnpqrs', { conSesion: false });
    expect(await screen.findByLabelText('Correo')).toBeTruthy();
    expect(paginaDeOrigen()).toBe('http://localhost:5195/c/12-abcdefghjkmnpqrs');
  });

  it.each(['https://otro.test', '//otro.test', '../salir', 'a'])(
    'no acepta %s como página de origen',
    async (desde) => {
      abrir(`/ingresar?desde=${encodeURIComponent(desde)}`, { conSesion: false });
      expect(await screen.findByLabelText('Correo')).toBeTruthy();
      expect(paginaDeOrigen()).toBe('http://localhost:5193');
    },
  );

  it('con la sesión iniciada, ingresar abre el inicio', async () => {
    const { enrutador } = abrir('/ingresar');
    expect(await screen.findByRole('navigation', { name: 'Principal' })).toBeTruthy();
    expect(enrutador.state.location.pathname).toBe('/');
    expect(irAlSitio).not.toHaveBeenCalled();
  });

  it('cierra la sesión', async () => {
    const { usuario, enviadas, almacen } = abrir('/ventas');
    await usuario.click(await screen.findByRole('button', { name: 'Cerrar sesión' }));
    expect(await screen.findByRole('heading', { name: 'Inicia sesión' })).toBeTruthy();
    expect(enviadas().map(({ ruta }) => ruta)).toEqual(['/v1/sesion/cierre']);
    expect(almacen.leer()).toBeNull();
  });
});

describe('crear contraseña', () => {
  it('borra el enlace de la barra y no lo pone en la consulta', async () => {
    const reemplazar = vi.spyOn(window.history, 'replaceState');
    const { usuario, peticiones } = abrir('/crear-contrasena#enlace-secreto', { conSesion: false });
    await usuario.type(await screen.findByLabelText('Contraseña nueva'), 'corta');
    await usuario.type(screen.getByLabelText('Repite la contraseña'), 'corta');
    expect(bloqueado(boton('Guardar contraseña'))).toBe(true);
    await usuario.type(screen.getByLabelText('Contraseña nueva'), '-pero-larga');
    await usuario.type(screen.getByLabelText('Repite la contraseña'), '-pero-larga');
    await usuario.click(boton('Guardar contraseña'));
    expect(await screen.findByText('Tu contraseña está lista')).toBeTruthy();
    expect(peticiones).toMatchObject([
      {
        ruta: '/v1/acceso/contrasena',
        parametros: {},
        cuerpo: { enlace: 'enlace-secreto', contrasena: 'corta-pero-larga' },
      },
    ]);
    expect(reemplazar.mock.calls[0]?.[2]).not.toContain('#');
    reemplazar.mockRestore();
  });

  it.each(['#vencido', ''])('explica qué hacer si el enlace no sirve (%s)', async (enlace) => {
    const { usuario } = abrir(`/crear-contrasena${enlace}`, { conSesion: false });
    if (enlace !== '') {
      await usuario.type(await screen.findByLabelText('Contraseña nueva'), 'una-clave-larga');
      await usuario.type(screen.getByLabelText('Repite la contraseña'), 'una-clave-larga');
      await usuario.click(boton('Guardar contraseña'));
    }
    expect(await screen.findByText('Este enlace ya no sirve')).toBeTruthy();
  });
});

describe('mi cuenta', () => {
  it('activa y desactiva la verificación en dos pasos', async () => {
    const { usuario } = abrir('/cuenta');
    await usuario.click(await screen.findByRole('button', { name: 'Activar' }));
    const panel = await screen.findByRole('dialog', { name: 'Verificación en dos pasos' });
    expect(await within(panel).findByRole('img', { name: 'Código para tu app' })).toBeTruthy();
    const codigo = within(panel).getByLabelText('Código de 6 cifras');
    await usuario.type(codigo, '000000{Enter}');
    expect((await within(panel).findByRole('alert')).textContent).toContain('no coincide');
    await usuario.type(codigo, `${CODIGO}{Enter}`);
    await usuario.click(await screen.findByRole('button', { name: 'Desactivar' }));
    const aviso = screen.getByRole('dialog', { name: 'Desactivar la verificación en dos pasos' });
    await usuario.type(within(aviso).getByLabelText('Tu contraseña'), 'otra');
    await usuario.click(within(aviso).getByRole('button', { name: 'Desactivar' }));
    expect(await within(aviso).findByText('La contraseña no coincide.')).toBeTruthy();
    await usuario.clear(within(aviso).getByLabelText('Tu contraseña'));
    await usuario.type(
      within(aviso).getByLabelText('Tu contraseña'),
      `${CREDENCIALES.contrasena}{Enter}`,
    );
    expect(await screen.findByRole('button', { name: 'Activar' })).toBeTruthy();
  });
});

describe('personas', () => {
  it('crea una persona, le asigna un rol y crea su enlace', async () => {
    const { usuario, enviadas } = abrir('/configuracion/usuarios');
    await usuario.click(await screen.findByRole('button', { name: 'Nueva persona' }));
    await usuario.type(screen.getByLabelText('Nombre'), 'Lucía');
    await usuario.type(screen.getByLabelText('Usuario de caja'), 'lucia');
    await usuario.click(boton('Guardar'));
    expect(await screen.findByRole('heading', { name: 'Lucía' })).toBeTruthy();

    await usuario.click(boton('Asignar rol'));
    await usuario.click(await screen.findByRole('button', { name: /^Rol: / }));
    await usuario.click(await screen.findByRole('option', { name: 'Cajero' }));
    await usuario.click(boton(/^Dónde: /));
    await usuario.click(screen.getByRole('option', { name: 'Local de prueba B' }));
    await usuario.click(boton('Asignar'));
    expect(await screen.findByText('Local de prueba B')).toBeTruthy();

    await usuario.click(boton('Crear enlace'));
    const panel = screen.getByRole('dialog', { name: 'Acceso de Lucía' });
    await usuario.type(within(panel).getByLabelText('Correo'), 'lucia@ejemplo.test');
    await usuario.click(within(panel).getByRole('button', { name: 'Crear enlace' }));
    const enlace = await within(panel).findByLabelText<HTMLInputElement>('Enlace de acceso');
    expect(enlace.value).toBe(`${location.origin}/crear-contrasena#enlace-de-prueba`);
    expect(within(panel).getByText('También se lo enviamos a lucia@ejemplo.test')).toBeTruthy();
    await usuario.click(within(panel).getByRole('button', { name: 'Listo' }));
    expect(await screen.findByText('lucia@ejemplo.test')).toBeTruthy();
    expect(screen.queryByLabelText('Enlace de acceso')).toBeNull();

    expect(enviadas().map(({ cuerpo }) => cuerpo)).toEqual([
      { nombre: 'Lucía', puesto: null, usuario_pos: 'lucia', documento: null, telefono: null },
      { rol_id: 2, local_id: 2 },
      { correo: 'lucia@ejemplo.test' },
    ]);
    expect(enviadas().every(({ clave }) => clave !== null)).toBe(true);
  });

  it('desactiva con un motivo y reactiva', async () => {
    const { usuario, enviadas } = abrir('/configuracion/usuarios/2');
    await usuario.click(await screen.findByRole('button', { name: 'Desactivar' }));
    const aviso = screen.getByRole('dialog', { name: 'Desactivar Rosa de prueba' });
    expect(bloqueado(within(aviso).getByRole('button', { name: 'Desactivar' }))).toBe(true);
    await usuario.type(within(aviso).getByLabelText('Motivo'), 'Renunció');
    await usuario.click(within(aviso).getByRole('button', { name: 'Desactivar' }));
    await usuario.click(await screen.findByRole('button', { name: 'Reactivar' }));
    expect(await screen.findByRole('button', { name: 'Desactivar' })).toBeTruthy();
    expect(enviadas()).toMatchObject([
      { ruta: '/v1/usuarios/2/baja', cuerpo: { motivo: 'Renunció' } },
      { ruta: '/v1/usuarios/2/alta' },
    ]);
  });

  it('crea su PIN y hace una excepción a su rol', async () => {
    const { usuario, enviadas } = abrir('/configuracion/usuarios/2');
    await usuario.click(await screen.findByRole('button', { name: 'Crear PIN' }));
    const panel = screen.getByRole('dialog', { name: 'PIN de Rosa de prueba' });
    const guardar = within(panel).getByRole('button', { name: 'Guardar' });
    await usuario.type(within(panel).getByLabelText('PIN de 4 a 6 números'), '48a2');
    expect(bloqueado(guardar)).toBe(true);
    await usuario.type(within(panel).getByLabelText('PIN de 4 a 6 números'), '6');
    await usuario.click(guardar);
    expect(await screen.findByRole('button', { name: 'Cambiar PIN' })).toBeTruthy();
    await usuario.click(boton('PIN para entrar a la caja: Según su rol'));
    await usuario.click(await screen.findByRole('option', { name: 'No lo necesita' }));
    await usuario.click(
      await screen.findByRole('button', { name: 'PIN para entrar a la caja: No lo necesita' }),
    );
    await usuario.click(await screen.findByRole('option', { name: 'Según su rol' }));
    await screen.findByRole('button', { name: 'PIN para entrar a la caja: Según su rol' });
    expect(enviadas()).toMatchObject([
      { ruta: '/v1/usuarios/2/pin', cuerpo: { pin: '4826' } },
      { ruta: '/v1/usuarios/2', cuerpo: { pide_pin: false } },
      { ruta: '/v1/usuarios/2', cuerpo: { pide_pin: null } },
    ]);
  });

  it('retira un rol y no deja cambiar el acceso propio', async () => {
    const { usuario, enviadas, enrutador } = abrir('/configuracion/usuarios/2');
    await usuario.click(await screen.findByRole('button', { name: 'Retirar' }));
    const aviso = screen.getByRole('dialog', { name: 'Retirar el rol Cajero' });
    await usuario.type(within(aviso).getByLabelText('Motivo'), 'Cambio de puesto');
    await usuario.click(within(aviso).getByRole('button', { name: 'Retirar' }));
    expect(await screen.findByText('Todavía no tiene un rol')).toBeTruthy();
    expect(enviadas()[0]?.ruta).toMatch(/^\/v1\/asignaciones\/\d+\/retiro$/);
    await enrutador.navigate('/configuracion/usuarios');
    const fila = await screen.findByRole('row', { name: /Persona de prueba/ });
    expect(bloqueado(within(fila).getByRole('button', { name: /^Desactivar/ }))).toBe(true);
    await enrutador.navigate('/configuracion/usuarios/1');
    await screen.findByRole('heading', { name: 'Persona de prueba', level: 2 });
    for (const nombre of ['Desactivar', 'Asignar rol', 'Retirar']) {
      expect(bloqueado(boton(nombre))).toBe(true);
    }
    expect(screen.queryByRole('button', { name: /^PIN para entrar/ })).toBeNull();
  });
});

describe('roles', () => {
  it('crea un rol copiando otro y cambia sus permisos', async () => {
    const { usuario, enviadas } = abrir('/configuracion/roles');
    await usuario.click(await screen.findByRole('button', { name: 'Nuevo rol' }));
    await usuario.click(boton(/^Copiar permisos de: /));
    await usuario.click(await screen.findByRole('option', { name: 'Cajero' }));
    await usuario.type(screen.getByLabelText('Nombre'), 'Caja de noche');
    await usuario.click(boton('Guardar'));
    const tomar = await screen.findByRole('switch', { name: 'Tomar pedido' });
    expect(tomar.getAttribute('aria-checked')).toBe('false');
    await usuario.click(tomar);
    await waitFor(() => {
      expect(tomar.getAttribute('aria-checked')).toBe('true');
    });
    const cobrar = screen.getByRole('switch', { name: 'Cobrar' });
    await usuario.click(cobrar);
    const aviso = screen.getByRole('dialog', { name: 'Retirar un permiso' });
    await usuario.type(within(aviso).getByLabelText('Motivo'), 'Solo toma pedidos');
    await usuario.click(within(aviso).getByRole('button', { name: 'Retirar' }));
    await waitFor(() => {
      expect(cobrar.getAttribute('aria-checked')).toBe('false');
    });
    expect(enviadas().map(({ cuerpo }) => cuerpo)).toEqual([
      { copiar_de: 2, nombre: 'Caja de noche' },
      { permiso: 'pedido.tomar' },
      { permiso: 'venta.cobrar', motivo: 'Solo toma pedidos' },
    ]);
  });

  it('dice sin tope cuando el rol puede pasarlo', async () => {
    abrir('/configuracion/roles/1');
    expect(await screen.findByText('Sin tope')).toBeTruthy();
  });

  it('en un rol de fábrica solo cambian los topes', async () => {
    const { usuario, enviadas } = abrir('/configuracion/roles/2');
    expect(bloqueado(await screen.findByRole('switch', { name: 'Cobrar' }))).toBe(true);
    expect(bloqueado(boton('Archivar'))).toBe(true);
    await usuario.click(boton('Editar'));
    expect(screen.getByLabelText<HTMLInputElement>('Nombre').disabled).toBe(true);
    const tope = screen.getByLabelText('Descuento máximo sin autorización');
    await usuario.clear(tope);
    await usuario.type(tope, '12.5');
    await usuario.click(boton('Guardar'));
    await waitFor(() => {
      expect(enviadas()[0]?.cuerpo).toEqual({
        tope_descuento_bp: 1250,
        tope_cortesia_cent: 2000,
        tope_faltante_cent: 500,
        pide_pin: true,
        autoriza_lo_propio: true,
      });
    });
  });

  it('apaga el PIN y la autorización propia de un rol', async () => {
    const { usuario, enviadas } = abrir('/configuracion/roles/2');
    expect(await screen.findByText('Lo pide')).toBeTruthy();
    await usuario.click(boton('Editar'));
    await usuario.click(screen.getByRole('switch', { name: /^Pedir PIN/ }));
    await usuario.click(screen.getByRole('switch', { name: /^Puede autorizar/ }));
    await usuario.click(boton('Guardar'));
    expect(await screen.findByText('No lo pide')).toBeTruthy();
    expect(screen.getByText('Debe hacerlo otra persona')).toBeTruthy();
    expect(enviadas()[0]?.cuerpo).toMatchObject({ pide_pin: false, autoriza_lo_propio: false });
  });

  it('muestra por qué no se pudo archivar', async () => {
    const { usuario } = abrir('/configuracion/roles/3', {
      intervenir: ({ ruta }) =>
        ruta.endsWith('/baja')
          ? new Response(
              JSON.stringify({
                codigo: 'rol_en_uso',
                title: 'x',
                detalle: 'Hay personas con este rol.',
              }),
              { status: 409 },
            )
          : undefined,
    });
    await usuario.click(await screen.findByRole('button', { name: 'Archivar' }));
    const aviso = screen.getByRole('dialog', { name: 'Archivar Encargado de noche' });
    await usuario.type(within(aviso).getByLabelText('Motivo'), 'Ya no se usa');
    await usuario.click(within(aviso).getByRole('button', { name: 'Archivar' }));
    expect(await within(aviso).findByText('Hay personas con este rol.')).toBeTruthy();
  });
});

describe('pantallas según los permisos', () => {
  it.each([
    [
      ['usuario.gestionar'],
      ['configuracion', 'configuracion.usuarios'],
      ['configuracion.roles', 'ventas'],
    ],
    [
      ['reporte.financiero'],
      ['carta', 'caja'],
      ['resumen', 'ventas', 'impacto', 'anulaciones', 'configuracion', 'personalizacion'],
    ],
    [
      ['configuracion.editar'],
      ['personalizacion.marca', 'configuracion.metas'],
      ['configuracion.usuarios'],
    ],
    [[], ['autoayuda', 'cuenta'], ['resumen', 'configuracion']],
  ])('%j', (capacidades, visibles, ocultas) => {
    const propias = new Set<string>(capacidades);
    for (const pantalla of visibles) expect(permite(propias, pantalla), pantalla).toBe(true);
    for (const pantalla of ocultas) expect(permite(propias, pantalla), pantalla).toBe(false);
  });
});
