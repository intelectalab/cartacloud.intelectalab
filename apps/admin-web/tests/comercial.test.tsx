import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createMemoryRouter } from 'react-router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { permite } from '../src/acceso/pantallasPermitidas';
import { RUTAS_LISTAS } from '../src/api/rutas';
import { comoComponentes, comoEfectos, escribirEfectos } from '../src/formulario/compuestos';
import { Panel } from '../src/Panel';
import { RUTAS_DEL_PANEL } from '../src/rutas';
import { PERMISOS, SESION } from './accesoDePrueba';
import { PROMOCION } from './comercialDePrueba';
import { apiDePrueba, type Peticion } from './ejemplos';
import { textoVisible, tieneTextoInterno } from './textoVisible';

const TODO = PERMISOS.map(({ codigo }) => codigo);

function abrir(ruta: string, intervenir?: (peticion: Peticion) => Response | undefined) {
  const api = apiDePrueba(intervenir, { sesion: { ...SESION, capacidades: TODO } });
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

type Usuario = ReturnType<typeof userEvent.setup>;
const boton = (name: string | RegExp) => screen.getByRole('button', { name });
async function elegir(usuario: Usuario, lista: RegExp, opcion: string) {
  await usuario.click(await screen.findByRole('button', { name: lista }));
  await usuario.click(await screen.findByRole('option', { name: opcion }));
}
const responder = (cuerpo: unknown) => new Response(JSON.stringify(cuerpo), { status: 200 });

const errores = vi.spyOn(console, 'error');
beforeEach(() => {
  errores.mockClear();
});
afterEach(() => {
  expect(errores.mock.calls).toEqual([]);
});

describe('combos', () => {
  it('crea un combo con un cambio permitido y su recargo', async () => {
    const { usuario, enviadas, enrutador } = abrir('/carta/combos');
    await usuario.click(await screen.findByRole('button', { name: 'Nuevo combo' }));
    await usuario.type(screen.getByLabelText('Nombre'), 'Combo A');
    await elegir(usuario, /^Categoría/, 'Fondos');
    await elegir(usuario, /^Plato 1/, 'Plato A');
    await usuario.click(boton('Agregar plato'));
    await elegir(usuario, /^Plato 2/, 'Plato B');
    await usuario.click(boton('Permitir un cambio en el plato 2'));
    await elegir(usuario, /^Cambio 1 del plato 2/, 'Plato C');
    await usuario.type(screen.getByLabelText('Recargo del cambio 1 del plato 2'), '2.50');
    await usuario.click(boton('Guardar'));
    await waitFor(() => {
      expect(enrutador.state.location.pathname).toBe('/carta/combos/40');
    });
    expect(enviadas()).toEqual([
      {
        metodo: 'POST',
        ruta: '/v1/combos',
        cuerpo: {
          nombre: 'Combo A',
          categoria_id: 1,
          componentes: [
            { producto_id: 1, cantidad: 1, sustitutos: [] },
            { producto_id: 2, cantidad: 1, sustitutos: [{ producto_id: 3, recargo_cent: 250 }] },
          ],
          descripcion: null,
          area_preparacion_id: null,
          tanda_sugerida: null,
        },
      },
    ]);
  });

  it('muestra sus platos y se archiva como un plato', async () => {
    const { usuario, enviadas } = abrir('/carta/productos/40');
    expect(await screen.findByText('No encontramos esta página')).toBeTruthy();
    const otro = abrir('/carta/platos/40');
    expect(await screen.findByText(/Plato C, \+ S\/ 2\.50/)).toBeTruthy();
    expect(otro.enrutador.state.location.pathname).toBe('/carta/combos/40');
    expect(enviadas()).toEqual([]);
    await usuario.click(boton('Archivar'));
    await usuario.type(await screen.findByLabelText('Motivo'), 'Ya no va');
    await usuario.click(
      within(screen.getByRole('dialog')).getByRole('button', { name: 'Archivar' }),
    );
    await waitFor(() => {
      expect(otro.enviadas()).toEqual([
        { metodo: 'POST', ruta: '/v1/productos/40/baja', cuerpo: { motivo: 'Ya no va' } },
      ]);
    });
  });

  it('revisa los platos y los cambios antes de enviar', () => {
    const escrito = (cambio: object) =>
      comoComponentes(JSON.stringify([{ plato: '1', cantidad: '1', cambios: [], ...cambio }]));
    expect(comoComponentes('')).toHaveProperty('error');
    expect(escrito({ cantidad: '0' })).toHaveProperty('error');
    expect(escrito({ cambios: [{ plato: '1', recargo: '' }] })).toHaveProperty('error');
    expect(escrito({ cambios: [{ plato: '2', recargo: 'x' }] })).toHaveProperty('error');
    expect(escrito({ cambios: [{ plato: '2', recargo: '' }] })).toEqual({
      valor: [{ producto_id: 1, cantidad: 1, sustitutos: [{ producto_id: 2, recargo_cent: 0 }] }],
    });
  });
});

describe('insumos de una opción', () => {
  it('muestra lo que cambia y guarda lo que suma o quita', async () => {
    const { usuario, enviadas } = abrir('/carta/opciones/2');
    await usuario.click(await screen.findByRole('button', { name: 'Insumos de Huevo' }));
    expect(await screen.findByText('-50 g')).toBeTruthy();
    await usuario.click(boton('Cambiar insumos'));
    await elegir(usuario, /^Suma o quita, insumo 1/, 'Suma');
    await usuario.click(boton('Guardar'));
    await waitFor(() => {
      expect(enviadas()).toMatchObject([
        { metodo: 'POST', cuerpo: { insumos: [{ insumo_id: 1, delta_mil: 50000 }] } },
      ]);
    });
  });

  it('se lee igual que se escribe', () => {
    const insumos = [{ insumo_id: 4, delta_mil: -1500 }];
    expect(comoEfectos(escribirEfectos(insumos))).toEqual({ valor: insumos });
    expect(comoEfectos('')).toEqual({ valor: [] });
  });
});

describe('promociones', () => {
  it('crea una con lo que pide el contrato', async () => {
    const { usuario, enviadas, enrutador } = abrir('/carta/promociones');
    await usuario.click(await screen.findByRole('button', { name: 'Nueva promoción' }));
    await usuario.type(screen.getByLabelText('Nombre'), 'Martes de dos');
    await elegir(usuario, /^Qué da/, 'Lleva más y paga menos');
    await usuario.type(screen.getByLabelText('Lleva'), '2');
    await usuario.type(screen.getByLabelText('Paga'), '1');
    await elegir(usuario, /^Platos/, 'Plato A');
    await usuario.click(boton('Mar'));
    await usuario.click(boton('Salón'));
    await usuario.click(screen.getByRole('switch', { name: 'Pide un cupón' }));
    await usuario.click(boton('Guardar'));
    await waitFor(() => {
      expect(enrutador.state.location.pathname).toBe('/carta/promociones/7');
    });
    expect(enviadas()[0]).toMatchObject({
      metodo: 'POST',
      ruta: '/v1/promociones',
      cuerpo: {
        nombre: 'Martes de dos',
        tipo: 'nxm',
        requiere_cupon: true,
        hasta: null,
        regla: {
          lleva: 2,
          paga: 1,
          porcentaje_bp: null,
          producto_ids: [1],
          categoria_ids: null,
          canales: ['salon'],
          dias: [2],
        },
      },
    });
  });

  it('una ya usada solo cambia nombre, último día y límites', async () => {
    const usada = { ...PROMOCION, usos: 12 };
    const { usuario, enviadas } = abrir('/carta/promociones/7', ({ metodo, ruta }) =>
      ruta === '/v1/promociones/7' && metodo === 'GET' ? responder(usada) : undefined,
    );
    await usuario.click(await screen.findByRole('button', { name: 'Editar' }));
    expect(screen.queryByLabelText('Lleva')).toBeNull();
    await usuario.type(screen.getByLabelText('Usos en total'), '50');
    await usuario.click(boton('Guardar'));
    await waitFor(() => {
      expect(enviadas()).toEqual([
        {
          metodo: 'PATCH',
          ruta: '/v1/promociones/7',
          cuerpo: {
            nombre: 'Martes de dos',
            hasta: null,
            usos_maximos: 50,
            usos_por_cliente: null,
          },
        },
      ]);
    });
  });

  it('crea un cupón con código propio', async () => {
    const { usuario, enviadas } = abrir('/carta/promociones/7');
    expect(await screen.findByText('VERANO')).toBeTruthy();
    await usuario.click(boton('Crear cupones'));
    await elegir(usuario, /^Cómo crearlos/, 'Un código que yo elijo');
    await usuario.type(screen.getByLabelText('Código'), 'INVIERNO');
    await usuario.click(boton('Crear'));
    await waitFor(() => {
      expect(enviadas()).toEqual([
        {
          metodo: 'POST',
          ruta: '/v1/promociones/7/cupones',
          cuerpo: { codigo: 'INVIERNO', usos_maximos: null },
        },
      ]);
    });
  });
});

describe('puntos', () => {
  it('configura el programa sin canje', async () => {
    const { usuario, enviadas } = abrir('/clientes?ver=puntos');
    await usuario.click(await screen.findByRole('button', { name: 'Configurar' }));
    await usuario.type(screen.getByLabelText('Un punto por cada'), '10');
    await usuario.type(screen.getByLabelText('Cada punto vale'), '0.50');
    await usuario.click(boton('Guardar'));
    await waitFor(() => {
      expect(enviadas()).toEqual([
        {
          metodo: 'PATCH',
          ruta: '/v1/programa-puntos',
          cuerpo: {
            activo: true,
            cent_por_punto: 1000,
            valor_punto_cent: 50,
            vence_meses: null,
            canje: null,
          },
        },
      ]);
    });
  });

  it('quita puntos a un cliente con su motivo', async () => {
    const { usuario, enviadas } = abrir('/clientes/3');
    expect(await screen.findByText('120 puntos')).toBeTruthy();
    await usuario.click(boton('Sumar o quitar'));
    await elegir(usuario, /^Qué haces/, 'Quitar puntos');
    await usuario.type(screen.getByLabelText('Cuántos'), '20');
    await usuario.type(screen.getByLabelText('Por qué'), 'Se registró dos veces');
    await usuario.click(boton('Guardar'));
    await waitFor(() => {
      expect(enviadas()).toEqual([
        {
          metodo: 'POST',
          ruta: '/v1/clientes/3/puntos',
          cuerpo: { puntos: -20, nota: 'Se registró dos veces' },
        },
      ]);
    });
  });
});

describe('subir la carta desde Excel', () => {
  const archivo = new File(['PK'], 'carta.xlsx');
  const subir = async (usuario: Usuario, cual = archivo) => {
    await usuario.upload(await screen.findByLabelText('Elegir archivo'), cual);
  };
  const revisar =
    (errores_: object[]) =>
    ({ ruta }: Peticion) => {
      if (ruta === '/v1/carta/importacion/revision') {
        return responder({ platos: 3, categorias: 1, grupos: 2, errores: errores_ });
      }
      return ruta === '/v1/carta/importacion'
        ? responder({ platos: 3, categorias: 1, grupos: 2 })
        : undefined;
    };

  it('con errores los muestra por fila y no deja guardar', async () => {
    const { usuario, enviadas } = abrir(
      '/carta/importar',
      revisar([{ hoja: 'Platos', fila: 4, columna: 'Precio', mensaje: 'Escribe el precio.' }]),
    );
    await subir(usuario);
    expect(await screen.findByText('Escribe el precio.')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Guardar la carta' })).toBeNull();
    expect(enviadas().map(({ ruta }) => ruta)).toEqual(['/v1/carta/importacion/revision']);
  });

  it('sin errores guarda el mismo archivo que se revisó', async () => {
    const { usuario, enviadas, enrutador } = abrir('/carta/importar', revisar([]));
    await subir(usuario);
    await usuario.click(await screen.findByRole('button', { name: 'Guardar la carta' }));
    await waitFor(() => {
      expect(enrutador.state.location.pathname).toBe('/carta/platos');
    });
    const [revisado, guardado] = enviadas();
    expect(guardado?.ruta).toBe('/v1/carta/importacion');
    expect(guardado?.cuerpo).toEqual(revisado?.cuerpo);
    expect(guardado?.cuerpo).toEqual({ archivo: 'UEs=' });
  });

  it('rechaza lo que no es Excel sin enviarlo', async () => {
    const { enviadas } = abrir('/carta/importar');
    await subir(userEvent.setup({ applyAccept: false }), new File(['a'], 'carta.pdf'));
    expect(await screen.findByText(/Usa un archivo de Excel/)).toBeTruthy();
    expect(enviadas()).toEqual([]);
  });
});

describe('sugerencias y resultados', () => {
  it.each([
    ['/carta/sugerencias', 'Va bien con esto'],
    ['/carta/sugerencias/5', 'Va bien con esto'],
    ['/carta/sugerencias?ver=juntos&local=1', '42 %'],
    ['/carta/sugerencias?ver=resultados', '40 %'],
    ['/carta/promociones?ver=resultados', 'S/ 400.00'],
    ['/carta/promociones/7', 'Lleva 2 y paga 1'],
    ['/carta/combos/40', 'Cocina caliente'],
  ])('%s muestra sus datos sin textos internos', async (ruta, texto) => {
    abrir(ruta);
    expect((await screen.findAllByText(texto, { exact: false })).length).toBeGreaterThan(0);
    expect(tieneTextoInterno(textoVisible(document))).toBeNull();
  });
});

describe('permisos', () => {
  it('son de toda la empresa, no de un solo local', () => {
    const permisos = new Set(['catalogo.editar', 'precio.editar']);
    for (const seccion of ['combos', 'promociones', 'sugerencias', 'importar']) {
      expect(permite(permisos, `carta.${seccion}`)).toBe(true);
      expect(permite(permisos, `carta.${seccion}`, new Set())).toBe(false);
    }
    expect(permite(new Set(['precio.editar']), 'carta.importar')).toBe(false);
  });
});
