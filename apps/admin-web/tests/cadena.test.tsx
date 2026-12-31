import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createMemoryRouter } from 'react-router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { DatosDeSesion } from '../src/acceso/Puerta';
import { RUTAS_LISTAS } from '../src/api/rutas';
import { Panel } from '../src/Panel';
import { RUTAS_DEL_PANEL } from '../src/rutas';
import { hoyEnLima, sumarMeses } from '../src/util/fechas';
import { fechaCorta } from '../src/util/formato';
import { PERMISOS, SESION } from './accesoDePrueba';
import { LISTA } from './cadenaDePrueba';
import { apiDePrueba } from './ejemplos';
import { textoVisible, tieneTextoInterno } from './textoVisible';

const TODO = [
  ...PERMISOS.map(({ codigo }) => codigo),
  'franquicia.gestionar',
  'cocina_central.gestionar',
];

function abrir(ruta: string, sesion: Partial<DatosDeSesion> = {}) {
  const api = apiDePrueba(undefined, { sesion: { ...SESION, capacidades: TODO, ...sesion } });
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
      .map(({ ruta: una, cuerpo }) => ({ ruta: una, cuerpo }));
  return { ...api, enrutador, enviadas, usuario: userEvent.setup() };
}

type Usuario = ReturnType<typeof userEvent.setup>;
const boton = (name: string | RegExp) => screen.getByRole('button', { name });
const pulsar = async (usuario: Usuario, name: string | RegExp) => {
  await usuario.click(await screen.findByRole('button', { name }));
};
const enDialogo = () => within(screen.getByRole('dialog'));
async function elegir(usuario: Usuario, lista: RegExp, opcion: string | RegExp) {
  await pulsar(usuario, lista);
  await usuario.click(await screen.findByRole('option', { name: opcion }));
}

const errores = vi.spyOn(console, 'error');
beforeEach(() => {
  errores.mockClear();
});
afterEach(() => {
  expect(errores.mock.calls).toEqual([]);
});

describe('pantallas de la cadena', () => {
  it.each([
    ['/personal?ver=listas', '19 de 21'],
    ['/personal?ver=listas&de=listas', 'Apertura de prueba'],
    ['/personal?ver=listas&de=incidencias', 'La cámara no enfría'],
    ['/personal/incidencias/5', 'Ver la lista'],
    ['/configuracion/listas-control', 'Apertura de prueba'],
    ['/configuracion/listas-control/1', 'La cámara está fría'],
    ['/insumos?ver=central&local=1', 'Central de prueba'],
    ['/red', 'Última auditoría'],
    ['/red?ver=central', 'L-21'],
    ['/red?ver=central&de=pedidos', 'Por despachar'],
    ['/red/lotes/21', 'A dónde llegó'],
    ['/red?ver=franquicias', 'Franquicia de prueba'],
    ['/red?ver=franquicias&de=ventas', 'no comparte sus ventas'],
    ['/red?ver=franquicias&de=regalias', 'Sin emitir'],
    ['/red?ver=franquicias&de=invitaciones', 'No hay invitaciones pendientes'],
    ['/red?ver=carta', 'Todavía no publicas tu carta'],
    ['/red/regalias/8', 'Regalía de octubre'],
    ['/configuracion/mi-marca', 'Tu empresa no es franquicia de ninguna marca'],
  ])('%s muestra sus datos sin textos internos', async (ruta, texto) => {
    abrir(ruta);
    expect((await screen.findAllByText(texto)).length).toBeGreaterThan(0);
    await waitFor(() => {
      expect(screen.queryByText('Cargando')).toBeNull();
    });
    expect(screen.queryByText('Esta pantalla dejó de funcionar')).toBeNull();
    expect(tieneTextoInterno(textoVisible(document))).toBeNull();
  });

  it('la tarjeta de regalías suma solo a quien comparte sus ventas', async () => {
    abrir('/red');
    const enlace = await screen.findByRole('link', { name: 'Regalías' });
    await waitFor(() => {
      expect(enlace.closest('.cifra')?.textContent).toContain('S/ 70.00');
    });
  });

  it('las franquicias y la cocina central no aparecen sin su permiso', async () => {
    const { peticiones } = abrir('/red', { capacidades: ['cadena.comparar'] });
    expect(await screen.findByText('Última auditoría')).toBeTruthy();
    expect(screen.getAllByRole('tab').map(({ textContent }) => textContent)).toEqual([
      'Comparativo',
    ]);
    expect(screen.queryByText('Regalías')).toBeNull();
    expect(peticiones.some(({ ruta }) => /franquicias|carta-maestra|lotes/.test(ruta))).toBe(false);
  });
});

describe('listas de control', () => {
  it('no se firma hasta cumplir lo obligatorio, con su foto', async () => {
    const { usuario, enviadas } = abrir(`/personal/listas/${LISTA}?local=1`);
    const firmar = await screen.findByRole('button', { name: 'Firmar' });
    expect(firmar.getAttribute('aria-disabled')).toBe('true');
    await usuario.click(boton('Cumple: La cocina está limpia'));
    await waitFor(() => {
      expect(boton('Cumple: La cocina está limpia').getAttribute('aria-pressed')).toBe('true');
    });
    await usuario.click(boton('Cumple: La cámara está fría'));
    expect(enDialogo().getByRole('button', { name: 'Guardar' }).getAttribute('aria-disabled')).toBe(
      'true',
    );
    await usuario.upload(
      screen.getByLabelText('Foto'),
      new File(['foto'], 'foto.png', { type: 'image/png' }),
    );
    expect(await screen.findByAltText('Foto elegida')).toBeTruthy();
    await usuario.click(enDialogo().getByRole('button', { name: 'Guardar' }));
    await pulsar(usuario, 'Ver la foto de La cámara está fría');
    expect(await screen.findByAltText('Foto del punto')).toBeTruthy();
    await usuario.click(boton('Firmar'));
    await usuario.click(enDialogo().getByRole('button', { name: 'Firmar' }));
    expect(await screen.findByText('Firmada')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Cumple: La cocina está limpia' })).toBeNull();
    expect(enviadas()).toEqual([
      {
        ruta: `/v1/listas-llenadas/${LISTA}/respuestas`,
        cuerpo: { item_id: 11, cumple: true },
      },
      {
        ruta: `/v1/listas-llenadas/${LISTA}/respuestas`,
        cuerpo: {
          item_id: 12,
          cumple: true,
          comentario: null,
          foto: 'data:image/png;base64,Zm90bw==',
        },
      },
      { ruta: `/v1/listas-llenadas/${LISTA}/firma`, cuerpo: undefined },
    ]);
  });

  it('al empezar una lista abre la que se creó', async () => {
    const { usuario, enviadas, enrutador } = abrir('/personal?ver=listas&de=listas&local=1');
    await pulsar(usuario, 'Empezar lista');
    await elegir(usuario, /^Lista: /, /^Apertura de prueba/);
    await usuario.click(boton('Empezar'));
    await waitFor(() => {
      expect(enrutador.state.location.pathname).toBe(`/personal/listas/${LISTA}`);
    });
    expect(enviadas()).toEqual([
      { ruta: '/v1/listas-llenadas', cuerpo: { plantilla_id: 1, local_id: 1 } },
    ]);
  });

  it('una incidencia se resuelve diciendo qué se hizo', async () => {
    const { usuario, enviadas } = abrir('/personal/incidencias/5');
    await pulsar(usuario, 'Resolver');
    await usuario.type(screen.getByLabelText('Qué se hizo'), 'Se cambió el motor');
    await usuario.click(boton('Guardar'));
    expect(await screen.findByText('Se cambió el motor')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Resolver' })).toBeNull();
    expect(enviadas()).toEqual([
      { ruta: '/v1/incidencias/5/solucion', cuerpo: { solucion: 'Se cambió el motor' } },
    ]);
  });

  it('una lista nueva guarda sus puntos en orden', async () => {
    const { usuario, enviadas } = abrir('/configuracion/listas-control');
    await pulsar(usuario, 'Nueva lista');
    await usuario.type(screen.getByLabelText('Nombre'), 'Cierre');
    await elegir(usuario, /^Para qué es/, 'Cierre');
    await usuario.type(screen.getByLabelText('Qué se revisa, punto 1'), 'Apagar luces');
    await usuario.click(boton('Agregar punto'));
    await usuario.click(boton('Guardar'));
    expect(await screen.findByText('Escribe qué se revisa.')).toBeTruthy();
    expect(enviadas()).toEqual([]);
    await usuario.type(screen.getByLabelText('Qué se revisa, punto 2'), 'Cerrar el gas');
    await usuario.click(screen.getByRole('switch', { name: 'Pide foto, punto 2' }));
    await usuario.click(boton('Subir el punto 2'));
    await usuario.click(boton('Guardar'));
    await waitFor(() => {
      expect(enviadas()).toEqual([
        {
          ruta: '/v1/listas-control',
          cuerpo: {
            nombre: 'Cierre',
            momento: 'cierre',
            items: [
              { texto: 'Cerrar el gas', obligatorio: true, exige_foto: true, peso: 1 },
              { texto: 'Apagar luces', obligatorio: true, exige_foto: false, peso: 1 },
            ],
          },
        },
      ]);
    });
  });
});

describe('filtros y comparación', () => {
  const elegirFiltro = async (usuario: Usuario, nombre: string, opcion: string) => {
    await pulsar(usuario, /^Filtro/);
    await elegir(usuario, new RegExp(`^${nombre}:`), opcion);
  };

  it.each([
    [
      '/personal?ver=listas&de=listas',
      'Tipo',
      'Apertura',
      'listas-llenadas',
      'momento',
      'apertura',
    ],
    ['/personal?ver=listas&de=listas', 'Estado', 'Firmada', 'listas-llenadas', 'estado', 'firmada'],
    [
      '/personal?ver=listas&de=listas',
      'Lista',
      'Apertura de prueba',
      'listas-llenadas',
      'plantilla_id',
      '1',
    ],
    ['/personal?ver=listas', 'Tipo', 'Cierre', 'reportes/listas-control', 'momento', 'cierre'],
    ['/configuracion/listas-control', 'Tipo', 'Cierre', 'listas-control', 'momento', 'cierre'],
    ['/red?ver=central', 'Disponibles', 'Agotados', 'lotes', 'con_saldo', 'false'],
    ['/red?ver=franquicias', 'Comparte sus ventas', 'No', 'franquicias', 'comparte', 'false'],
    [
      '/red?ver=franquicias&de=regalias',
      'Estado',
      'Por facturar',
      'regalias',
      'estado',
      'por_facturar',
    ],
    [
      '/red/franquicias/3',
      'Tipo',
      'No se ofrece',
      'franquicias/3/excepciones',
      'tipo',
      'no_se_ofrece',
    ],
  ])('%s filtra por %s en el servidor', async (ruta, nombre, opcion, recurso, clave, valor) => {
    const { usuario, peticiones } = abrir(ruta);
    const suya = () => peticiones.findLast((una) => una.ruta === `/v1/${recurso}`);
    await waitFor(() => {
      expect(suya()).toBeTruthy();
    });
    if (ruta.includes('/red/franquicias')) {
      const filtros = await screen.findAllByRole('button', { name: /^Filtro/ });
      await usuario.click(filtros.at(-1) as HTMLElement);
      await elegir(usuario, new RegExp(`^${nombre}:`), opcion);
    } else if (recurso === 'reportes/listas-control') {
      const [primero] = await screen.findAllByRole('button', { name: /^Filtro/ });
      await usuario.click(primero as HTMLElement);
      await elegir(usuario, new RegExp(`^${nombre}:`), opcion);
    } else await elegirFiltro(usuario, nombre, opcion);
    await waitFor(() => {
      expect(suya()?.parametros[clave]).toBe(valor);
    });
  });

  it.each([
    ['/personal?ver=listas&de=listas', 'listas-llenadas'],
    ['/personal?ver=listas&de=incidencias', 'incidencias'],
    ['/red?ver=central', 'lotes'],
    ['/red?ver=central&de=pedidos', 'pedidos-central'],
    ['/red?ver=franquicias&de=regalias', 'regalias'],
    ['/red?ver=franquicias&de=invitaciones', 'franquicias/invitaciones'],
  ])('%s busca en el servidor', async (ruta, recurso) => {
    const { usuario, peticiones } = abrir(ruta);
    await usuario.type(await screen.findByRole('textbox', { name: /^Buscar/ }), 'surco');
    await waitFor(() => {
      expect(peticiones.findLast((una) => una.ruta === `/v1/${recurso}`)?.parametros['q']).toBe(
        'surco',
      );
    });
  });

  it('la red junta propios y franquicias, y dice qué atender', async () => {
    const { usuario } = abrir('/red');
    const tabla = await screen.findByRole('table', { name: /locales comparados/ });
    const fila = await within(tabla).findByRole('row', { name: /Franquicia de prueba/ });
    for (const texto of ['Franquicia', '10', 'S/ 1,000.00', 'S/ 70.00']) {
      expect(within(fila).getAllByText(texto).length).toBeGreaterThan(0);
    }
    expect(within(tabla).getAllByText('Propio').length).toBeGreaterThan(0);
    expect(
      await screen.findByText('Falta preparar la regalía de Franquicia de prueba'),
    ).toBeTruthy();
    expect(screen.getByText('Franquicia reservada no comparte sus ventas')).toBeTruthy();
    expect(screen.getByRole('link', { name: '1 pedido por despachar' }).getAttribute('href')).toBe(
      '/red?ver=central&de=pedidos&estado=pedido',
    );
    expect(screen.getByText('2 listas sin firmar')).toBeTruthy();
    const [primero] = screen.getAllByRole('button', { name: /^Filtro/ });
    await usuario.click(primero as HTMLElement);
    await elegir(usuario, /^Tipo/, 'Franquicia');
    await waitFor(() => {
      expect(within(tabla).queryByText('Propio')).toBeNull();
    });
  });
});

describe('copiar un local', () => {
  it('muestra antes qué se copia y qué no', async () => {
    const { usuario, enviadas } = abrir('/configuracion/locales/1');
    await pulsar(usuario, 'Copiar');
    expect(await screen.findByText('Cocina caliente, Barra')).toBeTruthy();
    expect(screen.getByText('Series, cajas, impresoras, mesas ni personal')).toBeTruthy();
    await usuario.type(screen.getByLabelText('Nombre'), 'Local nuevo');
    await usuario.type(screen.getByLabelText('Dirección'), 'Calle de prueba 1');
    await usuario.clear(screen.getByLabelText('Código SUNAT'));
    await usuario.type(screen.getByLabelText('Código SUNAT'), '0002');
    await usuario.click(boton('Crear local'));
    await waitFor(() => {
      expect(enviadas()).toEqual([
        {
          ruta: '/v1/locales/1/copia',
          cuerpo: {
            nombre: 'Local nuevo',
            direccion: 'Calle de prueba 1',
            ubigeo: null,
            codigo_sunat: '0002',
          },
        },
      ]);
    });
  });
});

describe('franquicias', () => {
  it('prepara la regalía con la venta que se revisó, sin emitir factura', async () => {
    const { usuario, enviadas } = abrir('/red/franquicias/3');
    expect(await screen.findByText('Total sin IGV')).toBeTruthy();
    await usuario.click(boton('Preparar'));
    expect(enDialogo().getByText(/No se emite ninguna factura/)).toBeTruthy();
    await usuario.click(enDialogo().getByRole('button', { name: 'Preparar' }));
    await waitFor(() => {
      expect(enviadas()).toEqual([
        {
          ruta: '/v1/franquicias/3/regalias',
          cuerpo: { mes: sumarMeses(hoyEnLima().slice(0, 7), -1), venta_neta_cent: 100000 },
        },
      ]);
    });
  });

  it('el código de invitación se muestra una sola vez', async () => {
    const { usuario, enviadas } = abrir('/red?ver=franquicias&de=invitaciones');
    await pulsar(usuario, 'Invitar');
    await usuario.type(screen.getByLabelText('RUC de la empresa'), '20000000001');
    await usuario.type(screen.getByLabelText('Nombre'), 'Sede norte');
    await usuario.type(screen.getByLabelText('Regalía'), '5');
    await usuario.type(screen.getByLabelText('Marketing'), '2.5');
    await pulsar(usuario, /^Regalías desde/);
    await usuario.click(await screen.findByRole('button', { name: fechaCorta(hoyEnLima()) }));
    await usuario.click(boton('Crear código'));
    expect(await screen.findByDisplayValue('ABCD-EFGH')).toBeTruthy();
    await usuario.click(boton('Ya lo copié'));
    expect(screen.queryByDisplayValue('ABCD-EFGH')).toBeNull();
    expect(enviadas()).toEqual([
      {
        ruta: '/v1/franquicias/invitaciones',
        cuerpo: {
          ruc: '20000000001',
          nombre: 'Sede norte',
          regalia_bp: 500,
          marketing_bp: 250,
          desde: hoyEnLima(),
        },
      },
    ]);
  });

  it('el franquiciado ve las condiciones antes de unirse y no comparte si no lo pide', async () => {
    const { usuario, enviadas } = abrir('/configuracion/mi-marca');
    await pulsar(usuario, 'Tengo un código');
    await usuario.type(screen.getByLabelText('Código de invitación'), 'ABCD-EFGH');
    await usuario.click(boton('Ver condiciones'));
    expect(await screen.findByText('Marca de prueba')).toBeTruthy();
    await usuario.click(boton('Aceptar y unirme'));
    expect(await screen.findByText('Ceviche')).toBeTruthy();
    expect(boton('Adoptar carta N.º 2')).toBeTruthy();
    expect(enviadas().at(-1)).toEqual({
      ruta: '/v1/mi-marca',
      cuerpo: { codigo: 'ABCD-EFGH', comparte_reportes: false },
    });
  });
});

describe('cocina central', () => {
  it('una preparación sale diciendo su lote y puede salir de dos', async () => {
    const { usuario, enviadas } = abrir('/red/pedidos/1');
    await pulsar(usuario, 'Despachar');
    const panel = enDialogo();
    await usuario.click(panel.getByRole('button', { name: 'Despachar' }));
    expect(await screen.findByText('Elige de qué lote sale.')).toBeTruthy();
    await elegir(usuario, /^Lote de Salsa de prueba/, /^L-21/);
    await usuario.clear(screen.getByLabelText('Cuánto sale de Salsa de prueba'));
    await usuario.type(screen.getByLabelText('Cuánto sale de Salsa de prueba'), '6');
    await usuario.click(boton('Completar con otro lote'));
    const [, segunda] = screen.getAllByLabelText('Cuánto sale de Salsa de prueba');
    if (segunda) await usuario.type(segunda, '2');
    const listas = screen.getAllByRole('button', { name: /^Lote de Salsa de prueba/ });
    if (listas[1]) await usuario.click(listas[1]);
    await usuario.click(await screen.findByRole('option', { name: /^L-22/ }));
    await usuario.click(panel.getByRole('button', { name: 'Despachar' }));
    await waitFor(() => {
      expect(enviadas()).toEqual([
        {
          ruta: '/v1/pedidos-central/1/despacho',
          cuerpo: {
            lineas: [
              { linea_id: 31, despachado_mil: 6000, lote_id: 21 },
              { linea_id: 31, despachado_mil: 2000, lote_id: 22 },
            ],
          },
        },
      ]);
    });
  });

  it('si llega menos pide explicarlo', async () => {
    const { usuario, enviadas } = abrir('/insumos/pedidos/2?local=1');
    await pulsar(usuario, 'Recibir');
    const llego = screen.getByLabelText('Cuánto llegó de Salsa de prueba, lote L-21');
    await usuario.clear(llego);
    await usuario.type(llego, '7.5');
    await usuario.click(enDialogo().getByRole('button', { name: 'Recibir' }));
    expect(await screen.findByText('Explica la diferencia.')).toBeTruthy();
    expect(enviadas()).toEqual([]);
    await usuario.type(screen.getByLabelText('Qué pasó con la diferencia'), 'Llegó abierta');
    await usuario.click(enDialogo().getByRole('button', { name: 'Recibir' }));
    await waitFor(() => {
      expect(enviadas()).toEqual([
        {
          ruta: '/v1/pedidos-central/2/recepcion',
          cuerpo: { nota: 'Llegó abierta', lineas: [{ linea_id: 31, recibido_mil: 7500 }] },
        },
      ]);
    });
  });
});
