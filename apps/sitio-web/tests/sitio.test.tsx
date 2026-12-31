import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, expect, it, vi } from 'vitest';
import { estadoInicial, reducir, totalDe } from '../src/escenas/ventas';
import { conVista } from '../src/vista';
import { abrir, conAjustes, DATOS } from './sitioDePrueba';

afterEach(() => {
  vi.unstubAllGlobals();
});

const RUTAS = [
  ...DATOS.paginas.map(({ ruta }) => ruta),
  ...DATOS.articulos.map(({ ruta }) => `/blog${ruta}`),
];

it.each(RUTAS)('%s se abre con un solo título principal', (ruta) => {
  abrir(ruta);
  expect(screen.getAllByRole('heading', { level: 1 })).toHaveLength(1);
});

it('explica qué hacer cuando la página no existe', () => {
  abrir('/no-existe');
  expect(screen.getByRole('link', { name: 'Ir al inicio' })).toHaveProperty(
    'href',
    expect.stringContaining('/'),
  );
});

it('no muestra las promociones ni da por firmes los precios sin confirmar', () => {
  abrir('/precios');
  expect(screen.queryByText(/meses de regalo/)).toBeNull();
  expect(screen.getByText('Precios referenciales en soles.')).toBeTruthy();
  expect(screen.queryByLabelText('Escribir por WhatsApp')).toBeNull();
});

it('al confirmar, el precio anual reparte los meses de regalo', async () => {
  abrir(
    '/precios',
    conAjustes({
      confirmado: { precios: true, promociones: true },
      planes: [{ nombre: 'Local', precio_cent: 12000 }],
      meses_de_regalo: 2,
      contacto: { whatsapp: '51987654321' },
    }),
  );
  expect(screen.getByText('S/ 120')).toBeTruthy();
  await userEvent.click(screen.getByRole('button', { name: /Anual/ }));
  expect(screen.getByText('S/ 100')).toBeTruthy();
  expect(screen.queryByText('Precios referenciales en soles.')).toBeNull();
  expect(screen.getByLabelText('Escribir por WhatsApp')).toHaveProperty(
    'href',
    expect.stringContaining('https://wa.me/51987654321'),
  );
});

it('cada opción que se agrega al menú aparece', () => {
  abrir('/', conAjustes({ menu: [{ texto: 'Promociones', destino: '/precios' }] }));
  const menu = screen.getByRole('navigation', { name: 'Principal' });
  expect(within(menu).getByRole('link', { name: 'Promociones' })).toHaveProperty(
    'href',
    expect.stringContaining('/precios'),
  );
});

it('lo vacío que llega del panel no rompe la página', () => {
  abrir('/prueba', {
    ajustes: null,
    articulos: [],
    paginas: [
      {
        ruta: '/prueba',
        titulo: 'Prueba',
        contenido: {
          secciones: [
            { tipo: 'portada', titulo: null, botones: null },
            { tipo: 'tarjetas', elementos: null },
            { tipo: 'imagen', imagen: null },
            { tipo: 'planes' },
            { tipo: 'texto', cuerpo: null },
          ],
        },
      },
    ],
  });
  expect(screen.getByRole('heading', { level: 1 })).toBeTruthy();
});

async function llenar() {
  await userEvent.type(screen.getByLabelText('Tu nombre'), 'Rosa Quispe');
  await userEvent.type(screen.getByLabelText('Teléfono o WhatsApp'), '987 654 321');
  await userEvent.click(screen.getByLabelText('2 a 4'));
  await userEvent.click(screen.getByLabelText(/Acepto que me contacten/));
}

it('guarda al interesado y se lo confirma', async () => {
  const enviado = vi.fn<typeof fetch>(() =>
    Promise.resolve(new Response('{"recibido":true}', { status: 202 })),
  );
  vi.stubGlobal('fetch', enviado);
  abrir('/contacto?plan=Local');
  await llenar();
  await userEvent.click(screen.getByRole('button', { name: 'Quiero mi demo' }));
  expect(await screen.findByText('Ya tenemos tus datos')).toBeTruthy();
  const [ruta, opciones] = enviado.mock.calls[0] ?? [];
  expect(ruta).toBe('/v1/prospectos');
  expect(JSON.parse(opciones?.body as string)).toMatchObject({
    nombre: 'Rosa Quispe',
    telefono: '987654321',
    locales: '2-4',
    plan_interes: 'Local',
    consentimiento_contacto: true,
    consentimiento_marketing: false,
    pagina_origen: '/contacto',
  });
});

it('no dice que guardó cuando no pudo', async () => {
  vi.stubGlobal('fetch', () => Promise.reject(new TypeError('sin red')));
  abrir('/contacto');
  await llenar();
  await userEvent.click(screen.getByRole('button', { name: 'Quiero mi demo' }));
  expect(await screen.findByText(/No pudimos guardar tus datos/)).toBeTruthy();
  expect(screen.getByLabelText('Tu nombre')).toHaveProperty('value', 'Rosa Quispe');
});

it('sin aceptar el contacto no envía nada', async () => {
  const enviado = vi.fn();
  vi.stubGlobal('fetch', enviado);
  abrir('/contacto');
  await userEvent.click(screen.getByRole('button', { name: 'Quiero mi demo' }));
  expect(screen.getAllByRole('alert')).toHaveLength(3);
  expect(enviado).not.toHaveBeenCalled();
});

it('la caja sigue vendiendo sin internet y sube todo al volver, sin repetir números', () => {
  const vender = { tipo: 'cobrar' } as const;
  let caja = reducir(estadoInicial, { tipo: 'cable' });
  expect(totalDe(caja.cuenta)).toBe(5400);
  caja = [vender, vender, vender].reduce(reducir, caja);
  expect(caja.tiras.map(({ numero }) => numero)).toEqual([418, 419, 420]);
  expect(reducir(caja, { tipo: 'subir' })).toBe(caja);
  caja = reducir(caja, { tipo: 'cable' });
  for (let i = 0; i < 4; i += 1) caja = reducir(caja, { tipo: 'subir' });
  expect(caja.tiras).toEqual([]);
  expect(caja.siguiente).toBe(421);
});

it('la vista previa muestra el borrador sin tocar lo publicado', () => {
  const vista = conVista(DATOS, {
    tipo: 'cartacloud.vista',
    documento: 'pagina',
    titulo: 'Borrador',
    contenido: { secciones: [{ tipo: 'texto', titulo: 'Solo en borrador' }] },
  });
  abrir(vista.ruta, vista.datos);
  expect(screen.getByRole('heading', { level: 1, name: 'Solo en borrador' })).toBeTruthy();
  expect(DATOS.paginas.some(({ titulo }) => titulo === 'Borrador')).toBe(false);
});
