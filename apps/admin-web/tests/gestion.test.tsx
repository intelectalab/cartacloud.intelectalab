import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createMemoryRouter } from 'react-router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { DatosDeSesion } from '../src/acceso/Puerta';
import { RUTAS_LISTAS } from '../src/api/rutas';
import { pedidoDe } from '../src/componentes/Descargar';
import { Panel } from '../src/Panel';
import { RUTAS_DEL_PANEL } from '../src/rutas';
import { hoyOperativo } from '../src/util/fechas';
import { PERMISOS, SESION } from './accesoDePrueba';
import { apiDePrueba } from './ejemplos';
import { TURNO } from './gestionDePrueba';
import { textoVisible, tieneTextoInterno } from './textoVisible';

const EXPORTA = [...PERMISOS.map(({ codigo }) => codigo), 'caja.movimiento', 'datos.exportar'];

function abrir(ruta: string, sesion: Partial<DatosDeSesion> = { capacidades: EXPORTA }) {
  const api = apiDePrueba(undefined, { sesion: { ...SESION, ...sesion } });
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

const errores = vi.spyOn(console, 'error');
beforeEach(() => {
  errores.mockClear();
});
afterEach(() => {
  expect(errores.mock.calls).toEqual([]);
});

describe('por revisar', () => {
  it('explica el caso y lo resuelve con una nota, sin tocar la venta', async () => {
    const { usuario, enviadas } = abrir('/por-revisar/4');
    expect(await screen.findByText('Compara el comprobante con lo que cobraste.')).toBeTruthy();
    expect(screen.getByText('B001-00000031')).toBeTruthy();
    await usuario.click(boton('Marcar como resuelto'));
    await usuario.click(boton('Guardar'));
    expect(enviadas()).toEqual([]);
    await usuario.type(screen.getByLabelText('Qué revisaste'), 'Se devolvió la diferencia');
    await usuario.click(boton('Guardar'));
    expect(await screen.findByText('Se devolvió la diferencia')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Marcar como resuelto' })).toBeNull();
    expect(enviadas()).toEqual([
      {
        metodo: 'POST',
        ruta: '/v1/revisiones/4/resolucion',
        cuerpo: { nota: 'Se devolvió la diferencia' },
      },
    ]);
  });

  it('las tarjetas filtran la lista', async () => {
    const { usuario, peticiones } = abrir('/por-revisar');
    await screen.findByText('No coincide el total ni el plato 2.');
    await usuario.click(screen.getByRole('link', { name: 'Stock negativo' }));
    await waitFor(() => {
      expect(
        peticiones.filter(({ ruta }) => ruta === '/v1/revisiones').at(-1)?.parametros,
      ).toMatchObject({ estado: 'pendiente', tipo: 'stock_negativo' });
    });
  });
});

describe('órdenes de compra', () => {
  it('crea una orden con su fecha y su precio', async () => {
    const { usuario, enviadas } = abrir('/compras?local=1');
    await usuario.click(await screen.findByRole('button', { name: 'Nueva orden' }));
    await elegir(usuario, /^Proveedor/, 'Avícola de prueba');
    await elegir(usuario, /^Insumo 1/, 'Ají amarillo');
    await usuario.type(screen.getByLabelText('Cantidad, insumo 1'), '10');
    await usuario.type(screen.getByLabelText('Precio con IGV, insumo 1'), '24.78');
    await usuario.click(boton('Guardar'));
    await waitFor(() => {
      expect(enviadas()).toEqual([
        {
          metodo: 'POST',
          ruta: '/v1/ordenes-compra',
          cuerpo: {
            local_id: 1,
            proveedor_id: 7,
            entrega_en: null,
            nota: null,
            lineas: [{ insumo_id: 1, cantidad_compra_mil: 10000, precio_unit_cent: 2478 }],
          },
        },
      ]);
    });
  });

  it('al recibir trae solo lo que falta y puede quedar pagada desde la caja', async () => {
    const { usuario, enviadas, enrutador } = abrir('/compras/ordenes/3?local=1');
    expect(await screen.findByText('Recibida en parte')).toBeTruthy();
    expect(boton('Editar').getAttribute('aria-disabled')).toBe('true');
    await usuario.click(boton('Recibir'));
    expect(screen.queryByRole('button', { name: /^Proveedor/ })).toBeNull();
    const cantidad = await screen.findByLabelText<HTMLInputElement>('Cantidad, insumo 1');
    expect(cantidad.value).toBe('4');
    await elegir(usuario, /^Comprobante: /, 'Boleta');
    await usuario.click(screen.getByLabelText(/^Ya la pagaste/));
    await elegir(usuario, /^Cómo pagaste/, 'Efectivo');
    await elegir(usuario, /^De dónde salió el efectivo/, 'Caja de prueba, turno de Persona A');
    await usuario.click(boton('Guardar'));
    await waitFor(() => {
      expect(enrutador.state.location.pathname).toBe('/compras/recibidas/40');
    });
    expect(enviadas()[0]?.cuerpo).toMatchObject({
      local_id: 1,
      proveedor_id: 7,
      orden_compra_id: 3,
      pago: { forma: 'efectivo', turno_id: TURNO, referencia: null },
      lineas: [{ insumo_id: 1, cantidad_compra_mil: 4000, precio_unit_compra_cent: 2478 }],
    });
  });

  it('cancelar pide el motivo', async () => {
    const { usuario, enviadas } = abrir('/compras/ordenes/3');
    await usuario.click(await screen.findByRole('button', { name: 'Cancelar orden' }));
    const ventana = within(await screen.findByRole('dialog'));
    await usuario.type(ventana.getByLabelText('Motivo'), 'Ya no llega');
    await usuario.click(ventana.getByRole('button', { name: 'Cancelar orden' }));
    await waitFor(() => {
      expect(enviadas()).toEqual([
        {
          metodo: 'POST',
          ruta: '/v1/ordenes-compra/3/cancelacion',
          cuerpo: { motivo: 'Ya no llega' },
        },
      ]);
    });
  });
});

describe('cuentas por pagar', () => {
  it('paga una parte y no deja pagar de más', async () => {
    const { usuario, enviadas } = abrir('/compras/cuentas/8');
    await usuario.click(await screen.findByRole('button', { name: 'Registrar pago' }));
    const monto = screen.getByLabelText(/^Monto/);
    await usuario.clear(monto);
    await usuario.type(monto, '100.01');
    await elegir(usuario, /^Cómo pagaste/, 'Yape');
    await usuario.click(boton('Guardar'));
    expect(screen.getByText('Escribe 100 o menos.')).toBeTruthy();
    expect(enviadas()).toEqual([]);
    await usuario.clear(monto);
    await usuario.type(monto, '50');
    await usuario.click(boton('Guardar'));
    await waitFor(() => {
      expect(enviadas()).toEqual([
        {
          metodo: 'POST',
          ruta: '/v1/cuentas-por-pagar/8/pagos',
          cuerpo: { monto_cent: 5000, forma: 'yape', referencia: null, turno_id: null },
        },
      ]);
    });
  });

  it('sin permiso de caja no ofrece pagar desde una caja', async () => {
    const { usuario, peticiones } = abrir('/compras/cuentas/8', {
      capacidades: ['compra.registrar'],
    });
    await usuario.click(await screen.findByRole('button', { name: 'Registrar pago' }));
    await elegir(usuario, /^Cómo pagaste/, 'Efectivo');
    expect(screen.queryByRole('button', { name: /^De dónde salió/ })).toBeNull();
    expect(peticiones.some(({ ruta }) => ruta.endsWith('/cajas'))).toBe(false);
  });

  it('las pantallas nuevas no muestran textos internos', async () => {
    for (const [ruta, texto] of [
      ['/compras?ver=pagar&local=1', 'Avícola de prueba'],
      ['/compras/cuentas/8', 'Falta pagar'],
      ['/por-revisar/4', 'Qué hacer'],
    ] as const) {
      abrir(ruta);
      expect((await screen.findAllByText(texto)).length).toBeGreaterThan(0);
      expect(tieneTextoInterno(textoVisible(document))).toBeNull();
      document.body.replaceChildren();
    }
  });
});

describe('descargar', () => {
  it('envía los filtros de la lista y guarda el archivo', async () => {
    const crear = vi.fn(() => 'blob:prueba');
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: crear, revokeObjectURL: vi.fn() }));
    const tocar = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
    const { usuario, enviadas } = abrir('/compras?ver=pagar&local=1&estado=vencida');
    await usuario.click(await screen.findByRole('button', { name: 'Descargar' }));
    await usuario.click(await screen.findByRole('button', { name: 'Excel' }));
    expect(await screen.findByText('Tu archivo se descargó.')).toBeTruthy();
    expect(enviadas()).toEqual([
      {
        metodo: 'POST',
        ruta: '/v1/exportaciones',
        cuerpo: {
          reporte: 'cuentas_por_pagar',
          formato: 'excel',
          local_id: 1,
          filtros: { estado: 'vencida' },
        },
      },
    ]);
    expect(crear).toHaveBeenCalledOnce();
    tocar.mockRestore();
    vi.unstubAllGlobals();
  });

  it('solo aparece con permiso en toda la empresa', async () => {
    abrir('/compras?ver=pagar&local=1', { capacidades: EXPORTA, capacidades_de_empresa: [] });
    expect(await screen.findByText('F001-20')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Descargar' })).toBeNull();
  });

  it('separa el local y las fechas de los demás filtros', () => {
    expect(
      pedidoDe(
        {
          reporte: 'mermas',
          parametros: { local_id: '2', desde: '2026-12-01', hasta: '2026-12-31', q: undefined },
        },
        'pdf',
      ),
    ).toEqual({
      reporte: 'mermas',
      formato: 'pdf',
      local_id: 2,
      desde: '2026-12-01',
      hasta: '2026-12-31',
    });
  });
});

describe('hoy según el día operativo', () => {
  it.each([
    ['2026-12-31T06:30:00Z', ['04:00'], '2026-12-30'],
    ['2026-12-31T09:00:00Z', ['04:00'], '2026-12-31'],
    ['2026-12-31T06:30:00Z', ['00:00'], '2026-12-31'],
    ['2026-12-31T08:00:00Z', ['02:00', '05:30'], '2026-12-30'],
    ['2026-12-31T06:30:00Z', [], '2026-12-31'],
  ])('a las %s con corte %j es %s', (ahora, cortes, dia) => {
    expect(hoyOperativo(cortes, new Date(ahora))).toBe(dia);
  });
});

describe('avisos y personas', () => {
  it('el aviso de stock abre la pestaña de stock', async () => {
    abrir('/');
    const aviso = await screen.findByRole('link', { name: /stock negativo/ });
    expect(aviso.getAttribute('href')).toContain('/insumos?local=1&ver=stock');
  });

  it('quien administra un local ve a su gente sin crearla ni ver sus datos', async () => {
    abrir('/configuracion/usuarios', {
      capacidades: ['usuario.gestionar'],
      capacidades_de_empresa: [],
      toda_la_empresa: false,
      locales: [{ id: 1, nombre: 'Local de prueba A' }],
    });
    expect(await screen.findByRole('heading', { name: 'Personas' })).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Nueva persona' })).toBeNull();
  });
});
