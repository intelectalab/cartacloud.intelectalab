import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createMemoryRouter } from 'react-router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { permite } from '../src/acceso/pantallasPermitidas';
import { RUTAS_LISTAS } from '../src/api/rutas';
import { preciosPorPlato } from '../src/carta/preciosPorPlato';
import { comoModificadores } from '../src/formulario/opciones';
import { Panel } from '../src/Panel';
import { RUTAS_DEL_PANEL } from '../src/rutas';
import { SESION } from './accesoDePrueba';
import { apiDePrueba, type Peticion } from './ejemplos';

function abrir(
  ruta: string,
  intervenir?: (peticion: Peticion) => Response | undefined,
  capacidades = SESION.capacidades,
) {
  const api = apiDePrueba(intervenir, { sesion: { ...SESION, capacidades } });
  const enrutador = createMemoryRouter(RUTAS_DEL_PANEL, { initialEntries: [ruta] });
  render(
    <Panel
      api={{ cliente: api.cliente, listas: RUTAS_LISTAS }}
      almacen={api.almacen}
      enrutador={enrutador}
    />,
  );
  const enviadas = () =>
    api.peticiones
      .filter(({ metodo }) => metodo !== 'GET')
      .map(({ metodo, ruta: una, cuerpo }) => ({ metodo, ruta: una, cuerpo }));
  return { ...api, enrutador, enviadas, usuario: userEvent.setup() };
}

const boton = (name: string | RegExp) => screen.getByRole('button', { name });
const bloqueado = (elemento: HTMLElement) => elemento.getAttribute('aria-disabled') === 'true';
const tarjeta = (titulo: string) =>
  within(screen.getByRole('heading', { name: titulo }).closest('section') as HTMLElement);

async function elegir(
  usuario: ReturnType<typeof userEvent.setup>,
  lista: RegExp,
  opcion: string | RegExp,
) {
  await usuario.click(await screen.findByRole('button', { name: lista }));
  await usuario.click(await screen.findByRole('option', { name: opcion }));
}

const errores = vi.spyOn(console, 'error');
beforeEach(() => {
  errores.mockClear();
});
afterEach(() => {
  expect(errores.mock.calls).toEqual([]);
});

describe('platos', () => {
  it('crea un plato con lo que pide el contrato y abre su detalle', async () => {
    const { usuario, enviadas } = abrir('/carta/platos');
    await usuario.click(await screen.findByRole('button', { name: 'Nuevo plato' }));
    await usuario.type(screen.getByLabelText('Nombre'), 'Lomo saltado');
    await elegir(usuario, /^Categoría: /, 'Fondos');
    await usuario.click(boton('Guardar'));
    expect(await screen.findByRole('heading', { name: 'Lomo saltado' })).toBeTruthy();
    expect(screen.getByText('Todavía no tiene precio')).toBeTruthy();
    expect(enviadas()).toEqual([
      {
        metodo: 'POST',
        ruta: '/v1/productos',
        cuerpo: {
          nombre: 'Lomo saltado',
          categoria_id: 1,
          descripcion: null,
          area_preparacion_id: null,
          tanda_sugerida: null,
          afectacion_igv: '10',
          variante_de_id: null,
          codigo_sunat: null,
          aplica_icbper: false,
        },
      },
    ]);
  });

  it('filtra por categoría en el servidor', async () => {
    const { peticiones } = abrir('/carta/platos?categoria_id=2');
    expect(await screen.findByText('Nada coincide')).toBeTruthy();
    expect(
      peticiones.findLast(
        ({ ruta, parametros }) => ruta === '/v1/productos' && parametros['limite'] === '10',
      )?.parametros,
    ).toEqual({ limite: '10', categoria_id: '2', tipo: 'simple' });
  });

  it('solo ofrece platos principales como origen de una variante', async () => {
    const { usuario } = abrir('/carta/platos/2');
    await usuario.click(await screen.findByRole('button', { name: 'Editar' }));
    await usuario.click(await screen.findByRole('button', { name: /^Variante de: / }));
    const nombres = (await screen.findAllByRole('option')).map(({ textContent }) => textContent);
    expect(nombres).toContain('Plato A');
    expect(nombres).not.toContain('Plato B');
    expect(nombres).not.toContain('Plato H');
    expect(nombres).not.toContain('Plato A, medio');
  });

  it('crea una variante con los datos del plato principal', async () => {
    const { usuario, enviadas } = abrir('/carta/platos/1');
    expect(await screen.findByRole('link', { name: 'Plato A, medio' })).toBeTruthy();
    await usuario.click(boton('Nueva variante'));
    await usuario.type(screen.getByLabelText('Nombre'), 'Plato A, entero');
    await usuario.click(boton('Guardar'));
    expect(await screen.findByRole('heading', { name: 'Plato A, entero' })).toBeTruthy();
    expect(enviadas()[0]?.cuerpo).toMatchObject({
      variante_de_id: 1,
      categoria_id: 1,
      area_preparacion_id: 1,
    });
    expect(screen.queryByRole('heading', { name: 'Variantes' })).toBeNull();
  });

  it('archiva con motivo y reactiva', async () => {
    const { usuario, enviadas } = abrir('/carta/platos/2');
    await usuario.click(await screen.findByRole('button', { name: 'Archivar' }));
    const aviso = screen.getByRole('dialog');
    await usuario.type(within(aviso).getByLabelText('Motivo'), 'Ya no se prepara');
    await usuario.click(within(aviso).getByRole('button', { name: 'Archivar' }));
    const reactivar = await screen.findByRole('button', { name: 'Reactivar' });
    expect(bloqueado(boton('Nuevo precio'))).toBe(true);
    await usuario.click(reactivar);
    expect(await screen.findByRole('button', { name: 'Archivar' })).toBeTruthy();
    expect(enviadas()).toEqual([
      { metodo: 'POST', ruta: '/v1/productos/2/baja', cuerpo: { motivo: 'Ya no se prepara' } },
      { metodo: 'POST', ruta: '/v1/productos/2/alta', cuerpo: undefined },
    ]);
  });

  it('ordena los grupos de opciones del plato', async () => {
    const { usuario, enviadas } = abrir('/carta/platos/1');
    await usuario.click(await screen.findByRole('button', { name: 'Elegir grupos' }));
    expect(bloqueado(boton('Guardar'))).toBe(true);
    await usuario.click(await screen.findByRole('button', { name: 'Subir Extras' }));
    await usuario.click(boton('Guardar'));
    await waitFor(() => {
      expect(enviadas()).toEqual([
        { metodo: 'POST', ruta: '/v1/productos/1/modificador-grupos', cuerpo: { grupos: [2, 1] } },
      ]);
    });
  });

  it('marca agotado por local', async () => {
    const { usuario, enviadas } = abrir('/carta/platos/1');
    const enA = await screen.findByRole('switch', {
      name: 'Se puede vender en Local de prueba A',
    });
    const enB = screen.getByRole('switch', { name: 'Se puede vender en Local de prueba B' });
    expect([enA, enB].map((uno) => uno.getAttribute('aria-checked'))).toEqual(['true', 'false']);
    await usuario.click(enA);
    await waitFor(() => {
      expect(
        screen
          .getByRole('switch', { name: 'Se puede vender en Local de prueba A' })
          .getAttribute('aria-checked'),
      ).toBe('false');
    });
    expect(enviadas()).toEqual([
      { metodo: 'POST', ruta: '/v1/agotados', cuerpo: { local_id: 1, producto_id: 1 } },
    ]);
  });
});

describe('precios', () => {
  it('muestra el actual y el programado, y anula solo el programado', async () => {
    const { usuario, enviadas } = abrir('/carta/platos/1');
    expect(await screen.findByText('S/ 35.00')).toBeTruthy();
    const precios = tarjeta('Precios');
    expect(precios.getByText('S/ 32.00')).toBeTruthy();
    expect(precios.queryByText('S/ 29.00')).toBeNull();
    expect(precios.getAllByRole('button', { name: 'Anular' })).toHaveLength(1);
    await usuario.click(precios.getByRole('button', { name: 'Anular' }));
    const aviso = screen.getByRole('dialog');
    await usuario.type(within(aviso).getByLabelText('Motivo'), 'Se mantiene');
    await usuario.click(within(aviso).getByRole('button', { name: 'Anular' }));
    await waitFor(() => {
      expect(screen.queryByText('S/ 35.00')).toBeNull();
    });
    expect(enviadas()[0]?.ruta).toMatch(/^\/v1\/precios\/\d+\/anulacion$/);
  });

  it('uno que empieza ahora se envía sin fecha', async () => {
    const { usuario, enviadas } = abrir('/carta/platos/2');
    await usuario.click(await screen.findByRole('button', { name: 'Nuevo precio' }));
    await elegir(usuario, /^Lista de precios: /, 'Salón');
    await usuario.type(screen.getByLabelText('Precio'), '50.5');
    await usuario.click(boton('Guardar'));
    expect(await screen.findByText('S/ 50.50')).toBeTruthy();
    expect(enviadas()).toEqual([
      {
        metodo: 'POST',
        ruta: '/v1/listas-precio/1/precios',
        cuerpo: { producto_id: 2, precio_cent: 5050 },
      },
    ]);
  });

  it('uno programado lleva zona y segundos', async () => {
    const { usuario, enviadas } = abrir('/carta/precios/1');
    await usuario.click(await screen.findByRole('button', { name: 'Nuevo precio' }));
    await elegir(usuario, /^Plato: /, 'Plato C');
    await usuario.type(screen.getByLabelText('Precio'), '20');
    await elegir(usuario, /^Empieza: /, 'En otra fecha');
    await usuario.click(boton('Guardar'));
    expect(await screen.findByText('Completa este dato.')).toBeTruthy();
    expect(enviadas()).toEqual([]);
    await usuario.click(boton(/^Desde cuándo: /));
    const dias = document.querySelectorAll<HTMLButtonElement>('[data-dia]');
    const dia = dias[20]?.dataset['dia'] ?? '';
    await usuario.click(dias[20] as HTMLElement);
    await elegir(usuario, /^Hora de desde cuándo: /, '06:00');
    await usuario.click(boton('Guardar'));
    await waitFor(() => {
      expect(enviadas()[0]?.cuerpo).toEqual({
        producto_id: 3,
        precio_cent: 2000,
        vigente_desde: `${dia}T06:00:00-05:00`,
      });
    });
    expect(await screen.findByText('Aún no empieza')).toBeTruthy();
  });

  it('junta el actual y el próximo de cada plato', () => {
    const base = { lista_precio_id: 1, producto_id: 7 };
    const [suyo] = preciosPorPlato([
      {
        ...base,
        id: 1,
        precio_cent: 100,
        vigente_desde: '2026-01-01T00:00:00Z',
        programado: false,
      },
      {
        ...base,
        id: 2,
        precio_cent: 200,
        vigente_desde: '2026-02-01T00:00:00Z',
        programado: false,
      },
      { ...base, id: 3, precio_cent: 300, vigente_desde: '2027-03-01T00:00:00Z', programado: true },
      { ...base, id: 4, precio_cent: 400, vigente_desde: '2027-02-01T00:00:00Z', programado: true },
    ]);
    expect([suyo?.actual?.id, suyo?.proximo?.id]).toEqual([2, 4]);
  });

  it('una lista nueva sirve para todos los locales si no eliges uno', async () => {
    const { usuario, enviadas } = abrir('/carta/precios');
    await usuario.click(await screen.findByRole('button', { name: 'Nueva lista de precios' }));
    await usuario.type(screen.getByLabelText('Nombre'), 'Carta general');
    await usuario.click(boton('Guardar'));
    expect(await screen.findByText('Todos los locales')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Archivar' })).toBeNull();
    expect(enviadas()[0]?.cuerpo).toEqual({ nombre: 'Carta general', canal: null, local_id: null });
  });
});

describe('opciones', () => {
  it('un grupo nace con sus opciones', async () => {
    const { usuario, enviadas } = abrir('/carta/opciones');
    await usuario.click(await screen.findByRole('button', { name: 'Nuevo grupo' }));
    await usuario.type(screen.getByLabelText('Nombre'), 'Salsas');
    await usuario.click(boton('Guardar'));
    expect(await screen.findByText('Escribe al menos una opción.')).toBeTruthy();
    await usuario.type(screen.getByLabelText('Opción 1'), 'Ají');
    await usuario.click(boton('Agregar opción'));
    await usuario.type(screen.getByLabelText('Opción 2'), 'Tártara');
    await usuario.type(screen.getByLabelText('Precio adicional de la opción 2'), '1.5');
    await usuario.click(boton('Guardar'));
    expect(await screen.findByText('+ S/ 1.50')).toBeTruthy();
    expect(enviadas()[0]?.cuerpo).toEqual({
      nombre: 'Salsas',
      minimo: 0,
      maximo: 1,
      modificadores: [
        { nombre: 'Ají', precio_cent: 0 },
        { nombre: 'Tártara', precio_cent: 150 },
      ],
    });
  });

  it('agrega, edita, archiva y reactiva una opción', async () => {
    const { usuario, enviadas } = abrir('/carta/opciones/2');
    await usuario.click(await screen.findByRole('button', { name: 'Nueva opción' }));
    await usuario.type(screen.getByLabelText('Nombre'), 'Queso');
    await usuario.click(boton('Guardar'));
    await usuario.click(await screen.findByRole('button', { name: 'Editar Queso' }));
    const precio = screen.getByLabelText('Precio adicional');
    await usuario.clear(precio);
    await usuario.type(precio, '2');
    await usuario.click(boton('Guardar'));
    expect(await screen.findByText('+ S/ 2.00')).toBeTruthy();
    await usuario.click(boton('Reactivar Palta'));
    expect(await screen.findByRole('button', { name: 'Archivar Palta' })).toBeTruthy();
    expect(
      enviadas().map(({ metodo, ruta }) => `${metodo} ${ruta.replace(/\/\d+/g, '/n')}`),
    ).toEqual([
      'POST /v1/modificador-grupos/n/modificadores',
      'PATCH /v1/modificadores/n',
      'POST /v1/modificadores/n/alta',
    ]);
  });

  it('muestra el motivo del rechazo tal como llega', async () => {
    const detalle = 'El grupo se quedaría con menos opciones que su mínimo.';
    const { usuario } = abrir('/carta/opciones/1', ({ ruta }) =>
      ruta.endsWith('/baja')
        ? new Response(JSON.stringify({ codigo: 'faltan_opciones', title: 'x', detalle }), {
            status: 409,
          })
        : undefined,
    );
    await usuario.click(await screen.findByRole('button', { name: 'Archivar Bien cocido' }));
    const aviso = screen.getByRole('dialog');
    await usuario.type(within(aviso).getByLabelText('Motivo'), 'No se pide');
    await usuario.click(within(aviso).getByRole('button', { name: 'Archivar' }));
    expect(await within(aviso).findByText(detalle)).toBeTruthy();
  });

  it.each([
    [[{ nombre: 'Ají', precio: '1.234' }], 'Revisa el precio de Ají.'],
    [[{ nombre: ' ', precio: '2' }], 'Escribe el nombre de cada opción.'],
    [[{ nombre: '', precio: '' }], 'Escribe al menos una opción.'],
  ])('revisa lo escrito: %j', (escritas, error) => {
    expect(comoModificadores(JSON.stringify(escritas))).toEqual({ error });
  });
});

describe('agotados', () => {
  it('marca un plato y lo vuelve a vender', async () => {
    const { usuario, enviadas } = abrir('/carta/agotados?local=2');
    await usuario.click(await screen.findByRole('button', { name: 'Volver a vender' }));
    expect(await screen.findByText('Todo está disponible')).toBeTruthy();
    await usuario.click(boton('Marcar agotado'));
    const panel = screen.getByRole('dialog');
    await usuario.click(await within(panel).findByRole('button', { name: /^Plato: / }));
    await usuario.click(await screen.findByRole('option', { name: 'Plato B' }));
    await usuario.click(within(panel).getByRole('button', { name: 'Marcar agotado' }));
    await waitFor(() => {
      expect(screen.queryByRole('dialog')).toBeNull();
    });
    expect(await screen.findByText('Plato B')).toBeTruthy();
    expect(enviadas()).toEqual([
      { metodo: 'POST', ruta: '/v1/agotados/1/retiro', cuerpo: undefined },
      { metodo: 'POST', ruta: '/v1/agotados', cuerpo: { local_id: 2, producto_id: 2 } },
    ]);
  });
});

describe('secciones según los permisos', () => {
  it('precios y agotados piden además editar la carta', () => {
    const puede = (...capacidades: string[]) =>
      ['carta', 'carta.precios', 'carta.agotados'].map((una) => permite(new Set(capacidades), una));
    expect(puede('precio.editar', 'agotado.marcar')).toEqual([false, false, false]);
    expect(puede('precio.editar', 'catalogo.editar')).toEqual([true, true, false]);
    expect(puede('agotado.marcar', 'catalogo.editar')).toEqual([true, false, true]);
  });

  it('muestra solo lo que la persona puede usar', async () => {
    abrir('/carta', undefined, ['catalogo.editar']);
    const indice = await screen.findByRole('navigation', { name: 'Secciones de la carta' });
    expect(
      within(indice)
        .getAllByRole('link')
        .map(({ textContent }) => textContent),
    ).toEqual(['Platos', 'Combos', 'Categorías', 'Opciones', 'Sugerencias']);
  });
});
