import { cleanup, render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createMemoryRouter } from 'react-router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { permite } from '../src/acceso/pantallasPermitidas';
import type { DatosDeSesion } from '../src/acceso/Puerta';
import { RUTAS_LISTAS } from '../src/api/rutas';
import { Panel } from '../src/Panel';
import { RUTAS_DEL_PANEL } from '../src/rutas';
import { SESION } from './accesoDePrueba';
import { apiDePrueba } from './ejemplos';
import { CLIENTE, COTIZACION } from './eventosDePrueba';
import { textoVisible, tieneTextoInterno } from './textoVisible';

function abrir(
  ruta: string,
  { sesion = {}, datos = {} }: { sesion?: Partial<DatosDeSesion>; datos?: object } = {},
) {
  const api = apiDePrueba(
    ({ metodo, ruta: pedida }) =>
      metodo === 'GET' && pedida === '/v1/cotizaciones/7'
        ? new Response(JSON.stringify({ ...COTIZACION, ...datos }))
        : undefined,
    { sesion: { ...SESION, ...sesion } },
  );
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

const boton = (name: string) => screen.getByRole('button', { name });
const panel = () => within(screen.getByRole('dialog'));

const errores = vi.spyOn(console, 'error');
beforeEach(() => {
  errores.mockClear();
});
afterEach(() => {
  expect(errores.mock.calls).toEqual([]);
});

describe('eventos', () => {
  it('muestra las cifras y abre cada cotización en su página', async () => {
    const { usuario, enrutador } = abrir('/eventos');
    expect((await screen.findAllByText('S/ 12,000.00')).length).toBeGreaterThan(0);
    await usuario.click(await screen.findByText('EVE-0007'));
    expect(await screen.findByRole('heading', { name: 'Boda, EVE-0007' })).toBeTruthy();
    expect(enrutador.state.location.pathname).toBe('/eventos/cotizaciones/7');
    expect(screen.getByText('S/ 7,080.00')).toBeTruthy();
    expect(tieneTextoInterno(textoVisible(document))).toBeNull();
  });

  it('muestra los márgenes, avisa lo que costó de más y filtra por tipo', async () => {
    const { enrutador, peticiones, usuario } = abrir('/eventos', {
      sesion: { capacidades: ['reporte.financiero', 'configuracion.editar', 'receta.ver_costo'] },
    });
    expect(await screen.findByText('56.67 %')).toBeTruthy();
    const aviso = screen.getByRole('link', {
      name: 'Rosa Quispe costó 12\u00a0% más de lo cotizado',
    });
    expect(aviso.getAttribute('href')).toBe('/eventos/cotizaciones/7');
    await usuario.click(screen.getByRole('tab', { name: 'Por tipo de evento' }));
    expect(await screen.findByText('38.5 %')).toBeTruthy();
    await usuario.click(screen.getByRole('link', { name: 'Boda' }));
    expect(enrutador.state.location.search).toContain('tipo_evento=Boda');
    await waitFor(() => {
      expect(
        peticiones.some(
          ({ ruta, parametros }) =>
            ruta === '/v1/cotizaciones' && parametros['tipo_evento'] === 'Boda',
        ),
      ).toBe(true);
    });
  });

  it('sin permiso de costos no muestra las columnas de margen', async () => {
    abrir('/eventos', { sesion: { capacidades: ['reporte.financiero', 'configuracion.editar'] } });
    await screen.findByText('EVE-0007');
    expect(screen.queryByText('Margen cotizado')).toBeNull();
  });

  it('agrega un plato de la carta con su precio y para todas las personas', async () => {
    const { usuario, enviadas } = abrir('/eventos/cotizaciones/7');
    await usuario.click(await screen.findByRole('button', { name: 'Agregar plato' }));
    await usuario.click(await panel().findByRole('button', { name: /^Plato:/ }));
    await usuario.click(await screen.findByRole('option', { name: 'Lomo saltado' }));
    expect(panel().getByLabelText<HTMLInputElement>('Precio por unidad').value).toBe('35');
    await usuario.click(panel().getByRole('button', { name: 'Agregar' }));
    await waitFor(() => {
      expect(enviadas()).toEqual([
        {
          metodo: 'POST',
          ruta: '/v1/cotizaciones/7/lineas',
          cuerpo: { producto_id: 11, cantidad_mil: 100000, precio_unit_cent: 3500 },
        },
      ]);
    });
  });

  it('avanza de estado y pide el motivo al cancelar', async () => {
    const { usuario, enviadas } = abrir('/eventos/cotizaciones/7');
    await usuario.click(await screen.findByRole('button', { name: 'Marcar como enviada' }));
    await usuario.click(boton('Cancelar evento'));
    await usuario.type(panel().getByLabelText('Motivo'), 'Cambió de planes');
    await usuario.click(panel().getByRole('button', { name: 'Cancelar evento' }));
    await waitFor(() => {
      expect(enviadas().map(({ cuerpo }) => cuerpo)).toEqual([
        { estado: 'enviada' },
        { estado: 'cancelada', motivo: 'Cambió de planes' },
      ]);
    });
  });

  it('registra un adelanto solo cuando el evento está confirmado', async () => {
    abrir('/eventos/cotizaciones/7');
    const registrar = await screen.findByRole('button', { name: 'Registrar adelanto' });
    expect(registrar.getAttribute('aria-disabled')).toBe('true');
    cleanup();

    const { usuario, enviadas } = abrir('/eventos/cotizaciones/7', {
      datos: { estado: 'confirmada', puede_pasar_a: ['cancelada'] },
    });
    await usuario.click(await screen.findByRole('button', { name: 'Registrar adelanto' }));
    await usuario.type(panel().getByLabelText('Importe'), '500');
    await usuario.click(panel().getByRole('button', { name: /^Cómo pagó:/ }));
    await usuario.click(await screen.findByRole('option', { name: 'Yape' }));
    await usuario.click(panel().getByRole('button', { name: 'Guardar' }));
    await waitFor(() => {
      expect(enviadas()[0]?.cuerpo).toEqual({
        monto_cent: 50000,
        forma: 'yape',
        comprobante: null,
      });
    });
    expect(boton('Agregar plato').getAttribute('aria-disabled')).toBe('true');
    expect(boton('Cerrar evento').getAttribute('aria-disabled')).toBe('true');
  });

  it('no muestra costos ni enlaces a quien no puede verlos', async () => {
    abrir('/eventos/cotizaciones/7', {
      sesion: {
        capacidades: ['configuracion.editar'],
        capacidades_de_empresa: [],
        toda_la_empresa: false,
      },
      datos: { costos: null },
    });
    expect(await screen.findByText('Rosa Quispe')).toBeTruthy();
    expect(screen.queryByRole('heading', { name: 'Lo que te deja' })).toBeNull();
    expect(screen.queryByRole('link', { name: 'Rosa Quispe' })).toBeNull();
  });

  it('prepara la hoja para imprimir, sin costos', async () => {
    const imprimir = vi.fn();
    vi.stubGlobal('print', imprimir);
    const { usuario } = abrir('/eventos/cotizaciones/7/documento');
    const hoja = await screen.findByRole('article', { name: 'Cotización EVE-0007' });
    expect(hoja.textContent).toContain('Gracias por elegirnos.');
    expect(hoja.textContent).toContain('S/ 7,080.00');
    expect(hoja.textContent).not.toMatch(/costo|margen/i);
    await usuario.click(boton('Imprimir o guardar en PDF'));
    expect(imprimir).toHaveBeenCalledOnce();
    vi.unstubAllGlobals();
  });
});

describe('clientes', () => {
  it('registra permisos por separado y elimina los datos con confirmación', async () => {
    const { usuario, enviadas } = abrir('/clientes/3', {
      sesion: { capacidades: [...SESION.capacidades, 'datos.exportar'] },
    });
    expect(await screen.findByText('DNI 45678912')).toBeTruthy();
    expect(boton('Retirar')).toBeTruthy();
    await usuario.click(boton('Registrar'));
    await usuario.click(panel().getByRole('button', { name: /^Cómo lo dijo:/ }));
    await usuario.click(await screen.findByRole('option', { name: 'En el local' }));
    await usuario.type(panel().getByLabelText('Texto que aceptó'), 'Acepto ofertas');
    await usuario.click(panel().getByRole('button', { name: 'Guardar' }));
    await waitFor(() => {
      expect(enviadas()[0]?.cuerpo).toEqual({
        canal: 'presencial',
        texto_aceptado: 'Acepto ofertas',
        finalidad: 'marketing',
        otorgado: true,
      });
    });
    await usuario.click(boton('Eliminar datos'));
    expect(enviadas()).toHaveLength(1);
    await usuario.click(panel().getByRole('button', { name: 'Eliminar' }));
    await waitFor(() => {
      expect(enviadas()[1]?.ruta).toBe('/v1/clientes/3/anonimizacion');
    });
    expect(tieneTextoInterno(textoVisible(document))).toBeNull();
  });

  it('solo quien puede exportar ve cómo descargar o eliminar los datos', async () => {
    abrir('/clientes/3', { sesion: { capacidades: ['configuracion.editar'] } });
    expect(await screen.findByRole('heading', { name: CLIENTE.nombre })).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Eliminar datos' })).toBeNull();
  });

  it('lista las tarjetas sin su código y lo muestra dentro', async () => {
    const { usuario } = abrir('/clientes?ver=tarjetas');
    await usuario.click(await screen.findByText('K7QX'));
    expect(await screen.findByDisplayValue('ABCD-EFGH-JKMN-K7QX')).toBeTruthy();
  });

  it('es de quien administra toda la empresa', () => {
    const configura = new Set(['configuracion.editar']);
    expect(permite(configura, 'clientes', configura)).toBe(true);
    expect(permite(configura, 'clientes', new Set())).toBe(false);
    expect(permite(configura, 'eventos', new Set())).toBe(true);
  });
});
