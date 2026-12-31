import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createMemoryRouter } from 'react-router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { DatosDeSesion } from '../src/acceso/Puerta';
import { permite } from '../src/acceso/pantallasPermitidas';
import { RUTAS_LISTAS } from '../src/api/rutas';
import { costoFino } from '../src/insumos/cantidades';
import { Panel } from '../src/Panel';
import { RUTAS_DEL_PANEL } from '../src/rutas';
import { SESION } from './accesoDePrueba';
import { apiDePrueba, PLATOS, type Peticion } from './ejemplos';

function abrir(
  ruta: string,
  sesion: Partial<DatosDeSesion> = {},
  intervenir?: (peticion: Peticion) => Response | undefined,
) {
  const api = apiDePrueba(intervenir, { sesion: { ...SESION, ...sesion } });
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
const pestanas = () => screen.getAllByRole('tab').map(({ textContent }) => textContent);

const errores = vi.spyOn(console, 'error');
beforeEach(() => {
  errores.mockClear();
});
afterEach(() => {
  expect(errores.mock.calls).toEqual([]);
});

describe('stock', () => {
  it('muestra las cifras y el stock del local elegido', async () => {
    abrir('/insumos?ver=stock&local=1');
    expect(await screen.findByText('Limón')).toBeTruthy();
    expect(screen.getByText('en negativo')).toBeTruthy();
    expect((await screen.findAllByText('S/ 37,000.00')).length).toBeGreaterThan(1);
    expect(await screen.findByText('S/ 48.50')).toBeTruthy();
  });

  it('separa las mermas por clase y cada clase filtra la lista', async () => {
    const { usuario, peticiones } = abrir('/insumos?ver=mermas&local=1');
    const clases = within(await screen.findByRole('list', { name: 'Mermas por clase' }));
    expect(clases.getByText('S/ 145.50')).toBeTruthy();
    expect(clases.queryByRole('link', { name: 'De preparación' })).toBeNull();
    await usuario.click(clases.getByRole('link', { name: 'De almacén' }));
    await waitFor(() => {
      expect(
        peticiones.some(
          ({ ruta, parametros }) => ruta === '/v1/mermas' && parametros['clase'] === 'almacen',
        ),
      ).toBe(true);
    });
  });

  it('cuenta cómo se descuentan los insumos y filtra al tocar', async () => {
    const { usuario, peticiones } = abrir('/insumos?local=1');
    const modos = within(
      await screen.findByRole('list', { name: 'Cómo se descuentan tus insumos' }),
    );
    expect(modos.getByText('Limón, Pollo')).toBeTruthy();
    await usuario.click(modos.getByRole('link', { name: 'Por conteo periódico' }));
    await waitFor(() => {
      expect(
        peticiones.some(
          ({ ruta, parametros }) =>
            ruta === '/v1/insumos' && parametros['modo_descarga'] === 'conteo',
        ),
      ).toBe(true);
    });
  });

  it.each([
    ['/insumos?ver=conteos&local=1&estado=por_revisar', '/v1/conteos', 'estado', 'por_revisar'],
    ['/insumos?ver=stock&local=1&estado=negativo', '/v1/existencias', 'estado', 'negativo'],
    ['/compras?ver=recibidas&local=1&estado=vencida', '/v1/recepciones', 'estado', 'vencida'],
    ['/insumos/lista/1?local=1&tipo=merma', '/v1/insumos/1/kardex', 'tipo', 'merma'],
  ])('%s filtra en el servidor', async (ruta, pedida, filtro, valor) => {
    const { peticiones } = abrir(ruta);
    await waitFor(() => {
      expect(
        peticiones.some(
          ({ ruta: una, parametros }) => una === pedida && parametros[filtro] === valor,
        ),
      ).toBe(true);
    });
  });

  it('por comprar solo pide lo que falta', async () => {
    const { peticiones } = abrir('/insumos?ver=comprar&local=1');
    expect(await screen.findByText('Limón')).toBeTruthy();
    expect(screen.queryByText('Pollo')).toBeNull();
    expect(screen.getByText('3.5 g')).toBeTruthy();
    expect(
      peticiones.findLast(({ ruta }) => ruta === '/v1/existencias')?.parametros['por_comprar'],
    ).toBe('true');
  });

  it('sin local elegido lo pide y no consulta el stock', async () => {
    const { peticiones } = abrir('/insumos?ver=stock');
    expect(await screen.findByText('Elige un local para ver su stock')).toBeTruthy();
    expect(peticiones.some(({ ruta }) => /existencias|mermas|conteos/.test(ruta))).toBe(false);
  });

  it('cada persona ve solo sus secciones y no cambia lo que es de toda la empresa', async () => {
    abrir('/insumos?local=1', {
      capacidades: ['compra.registrar'],
      capacidades_de_empresa: [],
    });
    expect(await screen.findByText('Ají amarillo')).toBeTruthy();
    expect(pestanas()).toEqual(['Insumos']);
    expect(screen.queryByRole('button', { name: 'Nuevo insumo' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Archivar' })).toBeNull();
    expect(screen.queryByText('Valor del stock')).toBeNull();
  });

  it('el costo por gramo conserva sus decimales', () => {
    expect(costoFino(1850)).toBe('S/ 0.0185');
    expect(costoFino(2000)).toBe('S/ 0.02');
    expect(costoFino(-1005)).toBe('-S/ 0.01005');
  });
});

describe('compras', () => {
  it('registra una factura y dice con qué compara el aviso', async () => {
    const { usuario, enviadas, enrutador } = abrir('/compras?ver=recibidas&local=1');
    await usuario.click(await screen.findByRole('button', { name: 'Registrar compra' }));
    await elegir(usuario, /^Proveedor/, 'Avícola de prueba');
    await elegir(usuario, /^Insumo 1/, 'Ají amarillo');
    await usuario.type(screen.getByLabelText('Cantidad, insumo 1'), '2');
    await usuario.type(screen.getByLabelText('Precio con IGV, insumo 1'), '24.78');
    await usuario.type(screen.getByLabelText('IGV incluido, insumo 1'), '3.78');
    await usuario.click(boton('Guardar'));
    expect(
      await screen.findByText('Pollo subió 13.5 % frente a tu compra anterior en este local'),
    ).toBeTruthy();
    expect(enrutador.state.location.pathname).toBe('/compras/recibidas/40');
    expect(enviadas()).toEqual([
      {
        metodo: 'POST',
        ruta: '/v1/recepciones',
        cuerpo: {
          local_id: 1,
          proveedor_id: 7,
          tipo_comprobante: 'factura',
          doc_proveedor: null,
          lineas: [
            {
              insumo_id: 1,
              cantidad_compra_mil: 2000,
              precio_unit_compra_cent: 2478,
              igv_unit_compra_cent: 378,
            },
          ],
        },
      },
    ]);
  });

  it('con boleta pide un solo precio y marca la línea incompleta', async () => {
    const { usuario, enviadas } = abrir('/compras?ver=recibidas&local=1');
    await usuario.click(await screen.findByRole('button', { name: 'Registrar compra' }));
    await elegir(usuario, /^Proveedor/, 'Avícola de prueba');
    await elegir(usuario, /^Comprobante: /, 'Boleta');
    expect(screen.queryByLabelText('IGV incluido, insumo 1')).toBeNull();
    await elegir(usuario, /^Insumo 1/, 'Ají amarillo');
    await usuario.type(screen.getByLabelText('Cantidad, insumo 1'), '1');
    await usuario.click(boton('Guardar'));
    expect(screen.getByText('Completa: Precio pagado.')).toBeTruthy();
    expect(enviadas()).toEqual([]);
    await usuario.type(screen.getByLabelText('Precio pagado, insumo 1'), '118');
    await usuario.click(boton('Guardar'));
    await waitFor(() => {
      expect(enviadas()[0]?.cuerpo).toMatchObject({
        tipo_comprobante: 'boleta',
        lineas: [{ precio_unit_compra_cent: 11800, igv_unit_compra_cent: 0 }],
      });
    });
  });
});

describe('mermas y producción', () => {
  it('otra causa exige el detalle', async () => {
    const { usuario, enviadas } = abrir('/insumos?ver=mermas&local=1');
    await usuario.click(await screen.findByRole('button', { name: 'Registrar merma' }));
    await elegir(usuario, /^Insumo/, 'Ají amarillo');
    await usuario.type(screen.getByLabelText('Cuánto se perdió'), '250');
    await elegir(usuario, /^Qué pasó/, 'Otra causa');
    await usuario.click(boton('Guardar'));
    expect(screen.getByText('Completa este dato.')).toBeTruthy();
    await usuario.type(screen.getByLabelText('Detalle'), 'Se cayó');
    await usuario.click(boton('Guardar'));
    await waitFor(() => {
      expect(enviadas()[0]?.cuerpo).toEqual({
        local_id: 1,
        insumo_id: 1,
        cantidad_mil: 250000,
        causa: 'otro',
        detalle: 'Se cayó',
      });
    });
  });

  it('la producción solo ofrece preparaciones', async () => {
    const { usuario } = abrir('/insumos?ver=producciones&local=1');
    await usuario.click(await screen.findByRole('button', { name: 'Registrar producción' }));
    await usuario.click(await screen.findByRole('button', { name: /^Preparación/ }));
    expect(await screen.findByText('Todavía no hay preparaciones')).toBeTruthy();
  });
});

describe('conteo', () => {
  it('es ciego, guarda lo contado, pide las causas y cierra', async () => {
    const { usuario, enviadas } = abrir('/insumos?ver=conteos&local=1');
    await usuario.click(await screen.findByRole('button', { name: 'Empezar conteo' }));
    const contado = await screen.findByLabelText('Ají amarillo');
    expect(screen.queryByText(/Diferencia/)).toBeNull();
    await usuario.type(contado, '4.5');
    await usuario.click(boton('Guardar avance'));
    expect(await screen.findByText('Se guardó tu avance.')).toBeTruthy();
    await usuario.click(boton('Terminar de contar'));
    expect(screen.getByText(/Contaste 1 de 22 insumos/)).toBeTruthy();
    await usuario.click(boton('Terminar'));
    expect(await screen.findByText('Revisa las diferencias')).toBeTruthy();
    expect(boton('Cerrar conteo').getAttribute('aria-disabled')).toBe('true');
    await usuario.type(screen.getByLabelText(/Ají amarillo/), 'Se usó de más');
    await usuario.click(boton('Cerrar conteo'));
    expect(await screen.findByText('Lo que contaste')).toBeTruthy();
    expect(enviadas().map(({ ruta, cuerpo }) => [ruta, cuerpo])).toEqual([
      ['/v1/conteos', { local_id: 1 }],
      ['/v1/conteos/5/anotaciones', { lineas: [{ insumo_id: 1, contado_mil: 4500 }] }],
      ['/v1/conteos/5/declaracion', undefined],
      ['/v1/conteos/5/cierre', { causas: [{ insumo_id: 1, causa: 'Se usó de más' }] }],
    ]);
  });
});

describe('receta del plato', () => {
  it('se abre solo si la pides, y guarda una versión nueva', async () => {
    const { usuario, enviadas, peticiones } = abrir('/carta/platos/1?local=1');
    const ver = await screen.findByRole('button', { name: 'Ver la receta' });
    expect(peticiones.some(({ ruta }) => ruta.endsWith('/receta'))).toBe(false);
    await usuario.click(ver);
    await usuario.click(await screen.findByRole('button', { name: 'Escribir la receta' }));
    await elegir(usuario, /^Insumo 1/, 'Insumo de prueba 2');
    await usuario.type(screen.getByLabelText('Cantidad limpia, insumo 1'), '250');
    const aprovecha = screen.getByLabelText('Se aprovecha, insumo 1');
    await usuario.clear(aprovecha);
    await usuario.type(aprovecha, '80');
    await usuario.click(boton('Guardar'));
    expect(await screen.findByText(/Se aprovecha 80/)).toBeTruthy();
    expect(screen.getAllByText('S/ 5.78')).toHaveLength(2);
    expect(enviadas()).toEqual([
      {
        metodo: 'POST',
        ruta: '/v1/productos/1/receta',
        cuerpo: {
          procedimiento: null,
          ingredientes: [{ insumo_id: 2, cantidad_neta_mil: 250000, rendimiento_bp: 8000 }],
        },
      },
    ]);
  });

  it('quien no puede ver recetas no encuentra la tarjeta', async () => {
    abrir('/carta/platos/1', { capacidades: ['catalogo.editar'] });
    expect(await screen.findByRole('heading', { name: 'Precios' })).toBeTruthy();
    expect(screen.queryByRole('heading', { name: 'Receta' })).toBeNull();
  });
});

describe('margen de la carta', () => {
  it('dice qué falta y cambia de lista de precios', async () => {
    const { usuario, peticiones } = abrir('/carta/costos?local=1');
    expect(await screen.findByText('Falta: Limón')).toBeTruthy();
    expect(screen.getByText('Sin receta')).toBeTruthy();
    expect(screen.getByText('62.11 %')).toBeTruthy();
    await elegir(usuario, /^Lista de precios/, 'Delivery');
    expect(await screen.findByText('S/ 40.00')).toBeTruthy();
    expect(peticiones.at(-1)?.parametros).toEqual({ local_id: '1', lista_precio_id: '2' });
  });

  it('el mapa solo dibuja lo que se puede comparar y la tabla muestra todo', async () => {
    const [primero, segundo, ...otros] = PLATOS;
    abrir('/carta/margen?local=1', {}, ({ ruta }) =>
      ruta === '/v1/reportes/ingenieria-menu'
        ? new Response(
            JSON.stringify({
              categorias: [{ id: 1, nombre: 'Fondos' }],
              umbral_unidades_mil: 407400,
              umbral_contribucion_cent: 1433,
              platos: [
                {
                  ...primero,
                  contribucion_unit_cent: null,
                  contribucion_total_cent: null,
                  cuadrante: null,
                },
                { ...segundo, cuadrante: null },
                ...otros,
                {
                  ...primero,
                  producto_id: 999,
                  nombre: 'Plato sin pedidos',
                  unidades_mil: 0,
                  contribucion_unit_cent: null,
                  contribucion_total_cent: 0,
                  cuadrante: null,
                },
              ],
            }),
          )
        : undefined,
    );
    const mapa = await screen.findByRole('group', { name: /^Platos por unidades/ });
    expect(within(mapa).getAllByRole('button')).toHaveLength(6);
    expect(screen.getByText('Falta su costo')).toBeTruthy();
    expect(screen.getByText('Sin comparación')).toBeTruthy();
    expect(screen.getByText('Sin ventas')).toBeTruthy();
  });

  it.each(['costos', 'margen'])('%s explica que falta el régimen de impuestos', async (seccion) => {
    abrir(`/carta/${seccion}?local=1`, {}, ({ ruta }) =>
      /margen-carta|ingenieria-menu/.test(ruta)
        ? new Response(
            JSON.stringify({
              title: 'Datos inválidos',
              codigo: 'datos_invalidos',
              detalle: 'Revisa los campos marcados y vuelve a intentarlo.',
              campos: { fecha: 'La empresa no tiene un régimen de IGV para esa fecha.' },
            }),
            { status: 422 },
          )
        : undefined,
    );
    expect(
      await screen.findByText('Tu empresa todavía no tiene régimen de impuestos'),
    ).toBeTruthy();
  });

  it('cada sección pide su permiso', () => {
    expect(permite(new Set(['receta.ver_costo']), 'carta.costos')).toBe(true);
    expect(permite(new Set(['receta.ver']), 'carta.costos')).toBe(false);
    expect(permite(new Set(['receta.ver']), 'carta.margen')).toBe(false);
    expect(permite(new Set(['reporte.financiero']), 'carta.margen')).toBe(true);
  });
});
