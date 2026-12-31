import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createMemoryRouter } from 'react-router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { RUTAS_LISTAS } from '../src/api/rutas';
import { Panel } from '../src/Panel';
import { RUTAS_DEL_PANEL } from '../src/rutas';
import { SESION } from './accesoDePrueba';
import { apiDePrueba, COMPROBANTES, type Peticion } from './ejemplos';

const [BOLETA, RECHAZADA] = COMPROBANTES as [
  (typeof COMPROBANTES)[number],
  (typeof COMPROBANTES)[number],
];
const APAGADO = {
  ambiente: null,
  situacion: 'sin_datos',
  ruc: '20111111111',
  pendientes: 3,
  detenidos: 0,
  atrasados: 0,
  credencial: null,
};
const responder = (cuerpo: unknown, estado = 200) =>
  new Response(JSON.stringify(cuerpo), { status: estado });

function abrir(
  ruta: string,
  intervenir?: (peticion: Peticion) => Response | undefined,
  sesion = SESION,
) {
  const api = apiDePrueba(
    (peticion) =>
      intervenir?.(peticion) ??
      (peticion.metodo === 'GET' && peticion.ruta === '/v1/configuracion/sunat'
        ? responder(APAGADO)
        : undefined),
    { sesion },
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
  return { enrutador, enviadas, peticiones: api.peticiones, usuario: userEvent.setup() };
}

const boton = (name: string | RegExp) => screen.findByRole('button', { name });

const errores = vi.spyOn(console, 'error');
beforeEach(() => {
  errores.mockClear();
});
afterEach(() => {
  expect(errores.mock.calls).toEqual([]);
});

describe('comprobantes', () => {
  it('emite una nota solo por los platos devueltos', async () => {
    const { usuario, enviadas } = abrir(`/caja/comprobantes/${BOLETA.id}`);
    await usuario.click(await boton('Nota de crédito'));
    await usuario.click(await boton(/^Qué pasó: /));
    await usuario.click(
      await screen.findByRole('option', { name: 'Se devolvieron algunos platos' }),
    );
    await usuario.type(screen.getByRole('textbox', { name: 'Motivo' }), 'Llegó frío');
    await usuario.type(screen.getByRole('textbox', { name: 'Lomo saltado' }), '1');
    await usuario.click(await boton('Emitir'));
    await waitFor(() => {
      expect(enviadas()).toHaveLength(1);
    });
    expect(enviadas()[0]).toMatchObject({
      ruta: `/v1/comprobantes/${BOLETA.id}/nota-credito`,
      cuerpo: {
        motivo_codigo: '07',
        motivo: 'Llegó frío',
        lineas: [{ orden: 1, cantidad_mil: 1000 }],
      },
    });
  });

  it('cambia la boleta a factura y abre la factura', async () => {
    const { usuario, enviadas, enrutador } = abrir(`/caja/comprobantes/${BOLETA.id}`, ({ ruta }) =>
      ruta.endsWith('boleta-a-factura') ? responder({ factura: RECHAZADA }, 201) : undefined,
    );
    await usuario.click(await boton('Cambiar a factura'));
    await usuario.type(screen.getByRole('textbox', { name: 'RUC' }), '2013131295');
    await usuario.type(screen.getByRole('textbox', { name: 'Razón social' }), 'Cliente S.A.');
    await usuario.click(await boton('Emitir'));
    expect(await screen.findByText('Escribe las 11 cifras del RUC.')).toBeTruthy();
    await usuario.type(screen.getByRole('textbox', { name: 'RUC' }), '5');
    await usuario.click(await boton('Emitir'));
    await waitFor(() => {
      expect(enrutador.state.location.pathname).toBe(`/caja/comprobantes/${RECHAZADA.id}`);
    });
    expect(enviadas()[0]).toMatchObject({
      ruta: `/v1/ventas/${BOLETA.venta_id}/boleta-a-factura`,
      cuerpo: { ruc: '20131312955', comprobante_id: BOLETA.id },
    });
  });

  it('sin permiso solo se mira', async () => {
    const capacidades = SESION.capacidades.filter((una) => una !== 'comprobante.anular');
    abrir(`/caja/comprobantes/${BOLETA.id}`, undefined, { ...SESION, capacidades });
    expect(await screen.findByRole('heading', { name: `Boleta ${BOLETA.numero}` })).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Nota de crédito' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Dar de baja' })).toBeNull();
  });

  it('la hoja lleva el QR y avisa si falta enviarlo', async () => {
    const pendiente = COMPROBANTES[4];
    abrir(`/caja/comprobantes/${String(pendiente?.id)}/hoja`);
    const hoja = await screen.findByRole('article');
    expect(within(hoja).getByRole('img', { name: 'Código QR del comprobante' })).toBeTruthy();
    expect(within(hoja).getByText('Por enviar a SUNAT')).toBeTruthy();
    expect(within(hoja).getByText(/Representación impresa de la boleta electrónica/)).toBeTruthy();
  });
});

describe('lista de comprobantes', () => {
  const ultima = (peticiones: readonly Peticion[]) =>
    peticiones.filter(({ ruta }) => ruta === '/v1/comprobantes').at(-1)?.parametros;

  it.each([
    ['Estado', 'Rechazado', { estado: 'rechazado' }],
    ['Tipo', 'Factura', { tipo: '01' }],
    ['Caja', 'Caja de prueba, Local de prueba A', { caja_id: '1' }],
  ])('el filtro %s llega al servidor', async (nombre, opcion, esperado) => {
    const { usuario, peticiones } = abrir('/caja?ver=comprobantes');
    await screen.findByText('B001-00000001');
    await usuario.click(await boton('Filtro'));
    await usuario.click(await boton(new RegExp(`^${nombre}: `)));
    await usuario.click(await screen.findByRole('option', { name: opcion }));
    await waitFor(() => {
      expect(ultima(peticiones)).toMatchObject(esperado);
    });
  });

  it('busca por número o cliente en el servidor', async () => {
    const { usuario, peticiones } = abrir('/caja?ver=comprobantes');
    await usuario.type(await screen.findByLabelText('Buscar en comprobantes'), 'F001-2');
    await waitFor(() => {
      expect(ultima(peticiones)).toMatchObject({ q: 'F001-2' });
    });
  });

  it('las tarjetas muestran sus cifras', async () => {
    abrir('/caja');
    const cifra = async (nombre: string) =>
      (await screen.findByRole('link', { name: nombre })).closest('.cifra');
    await waitFor(async () => {
      expect((await cifra('Comprobantes'))?.textContent).toContain('8');
      expect((await cifra('Aceptados por SUNAT'))?.textContent).toContain('37.5');
      expect((await cifra('Rechazados'))?.textContent).toContain('1');
      expect((await cifra('Operaciones sin subir'))?.textContent).toContain('3');
    });
  });

  it('si ninguna caja informó lo que le falta subir, lo dice', async () => {
    abrir('/caja', ({ ruta }) =>
      ruta === '/v1/reportes/cajas'
        ? responder({
            datos: [
              {
                id: 1,
                nombre: 'Caja de prueba',
                local: 'Local de prueba A',
                equipo: 'Tableta 1',
                ultimo_contacto: null,
                turno_id: null,
                abierto_en: null,
                abrio: null,
                sin_subir: null,
                sin_subir_en: null,
              },
            ],
          })
        : undefined,
    );
    expect(await screen.findAllByText('Sin dato')).toHaveLength(2);
  });

  it('lo que necesita atención dice qué hacer y abre el comprobante', async () => {
    const { usuario, enrutador } = abrir('/caja');
    const bloque = (await screen.findByRole('heading', { name: 'Necesitan atención' })).closest(
      'section',
    ) as HTMLElement;
    expect(
      await within(bloque).findByText(/^Lee la observación y corrige ese dato para los siguientes/),
    ).toBeTruthy();
    expect(within(bloque).getByText(/^Solo espera/)).toBeTruthy();
    await usuario.click(within(bloque).getByRole('link', { name: /F001-00000002/ }));
    expect(enrutador.state.location.pathname).toBe(`/caja/comprobantes/${RECHAZADA.id}`);
  });
});

describe('datos de SUNAT', () => {
  it('dice que está apagado y envía los datos una sola vez', async () => {
    let guardado = false;
    const { usuario, enviadas } = abrir('/configuracion/sunat', ({ metodo, ruta }) => {
      if (metodo === 'POST') guardado = true;
      return guardado && ruta.startsWith('/v1/configuracion/sunat')
        ? responder({
            ...APAGADO,
            situacion: 'apagado',
            credencial: {
              titular: 'Empresa de prueba',
              usuario_sol: 'PRUEBA01',
              vigente_hasta: '2027-12-01T00:00:00Z',
              clave_comprobada_en: null,
              clave_rechazada_en: null,
              guardada_en: '2026-12-31T15:00:00Z',
              guardada_por: 'Ana',
            },
          })
        : undefined;
    });
    expect(await screen.findByText('El envío está apagado')).toBeTruthy();
    await usuario.click(await boton('Ingresar datos'));
    await usuario.upload(
      screen.getByLabelText('Elegir certificado'),
      new File(['hola'], 'prueba.pfx'),
    );
    expect(await screen.findByText('prueba.pfx')).toBeTruthy();
    await usuario.type(screen.getByLabelText('Contraseña del certificado'), 'ejemplo');
    await usuario.type(screen.getByLabelText('Usuario SOL secundario'), 'prueba01');
    await usuario.type(screen.getByLabelText('Clave de ese usuario'), 'ejemplo');
    await usuario.click(await boton('Guardar'));
    expect(await screen.findByText('Guardada, sin comprobar')).toBeTruthy();
    expect(enviadas()).toHaveLength(1);
    expect(enviadas()[0]?.cuerpo).toMatchObject({ certificado: 'aG9sYQ==' });
    expect(screen.queryByDisplayValue('ejemplo')).toBeNull();
  });
});
