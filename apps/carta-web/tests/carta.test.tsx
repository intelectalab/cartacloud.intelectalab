import { ProveedorDeMarca } from '@panel/marca/contexto';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { Rutas } from '../src/Rutas';
import type { Portal } from '../src/tipos';
import { CARTA, PEDIDO, PORTAL } from './ejemplos';

interface Envio {
  ruta: string;
  cuerpo: unknown;
  clave: string | null;
}

const json = (cuerpo: unknown, estado = 200) =>
  new Response(JSON.stringify(cuerpo), { status: estado });
const noEsta = () => json({ title: 'No está', codigo: 'no_encontrado', detalle: 'No está.' }, 404);

function abrir(
  ruta: string,
  portal: Partial<Portal> = {},
  responder: (envio: Envio, veces: number) => Response | undefined = () => undefined,
  lecturas: Record<string, unknown> = {},
) {
  const envios: Envio[] = [];
  vi.stubGlobal('fetch', (direccion: string, opciones: RequestInit = {}) => {
    const { pathname } = new URL(direccion, 'http://prueba.test');
    const una = pathname.replace('/v1/publico', '');
    if (opciones.method === 'POST') {
      const envio = {
        ruta: una,
        cuerpo:
          typeof opciones.body === 'string' ? (JSON.parse(opciones.body) as unknown) : undefined,
        clave: new Headers(opciones.headers).get('Idempotency-Key'),
      };
      envios.push(envio);
      return Promise.resolve(
        responder(envio, envios.length) ?? json({ codigo: 'M4', seguimiento: '1-seguir' }, 201),
      );
    }
    const cuerpo = {
      '/enlaces/1-mesa': { ...PORTAL, ...portal },
      '/enlaces/1-mesa/carta': CARTA,
      '/pedidos/1-seguir': PEDIDO,
      ...lecturas,
    }[una];
    return Promise.resolve(cuerpo === undefined ? noEsta() : json(cuerpo));
  });
  render(
    <ProveedorDeMarca>
      <MemoryRouter initialEntries={[ruta]}>
        <Rutas />
      </MemoryRouter>
    </ProveedorDeMarca>,
  );
  return { envios, usuario: userEvent.setup() };
}

afterEach(() => {
  vi.unstubAllGlobals();
});

async function agregarChicha(usuario: ReturnType<typeof userEvent.setup>) {
  await usuario.click(await screen.findByRole('button', { name: /Chicha/ }));
  await usuario.click(screen.getByRole('button', { name: /^Agregar S\// }));
  await usuario.click(screen.getByRole('button', { name: /Ver mi pedido/ }));
}

describe('carta', () => {
  it('muestra la mesa, los platos y sus alérgenos', async () => {
    const { usuario } = abrir('/c/1-mesa');
    expect(await screen.findByText('La Picantería')).toBeTruthy();
    expect(screen.getByText('Mesa').parentElement?.textContent).toBe('Mesa 7');
    expect(await screen.findByText('Contiene soya')).toBeTruthy();
    await usuario.click(screen.getByRole('button', { name: /Chicha/ }));
    expect(screen.getByText('Alérgenos: consulta con el personal.')).toBeTruthy();
  });

  it('solo la carta del local enlaza el acceso del personal', async () => {
    abrir('/c/1-mesa', { tipo: 'local', mesa: null });
    const enlace = await screen.findByRole('link', { name: 'Acceso del personal' });
    expect(enlace.getAttribute('href')).toBe('http://localhost:5190/ingresar?desde=1-mesa');
  });

  it.each(['mesa', 'autopedido', 'listos'] as const)(
    'un enlace de tipo %s no muestra el acceso del personal',
    async (tipo) => {
      abrir('/c/1-mesa', { tipo });
      await screen.findByText('Contiene soya');
      expect(screen.queryByText('Acceso del personal')).toBeNull();
    },
  );

  it('carga aunque se abra en segundo plano', async () => {
    const oculta = vi.spyOn(document, 'hidden', 'get').mockReturnValue(true);
    abrir('/c/1-mesa');
    expect(await screen.findByRole('button', { name: /Chicha/ })).toBeTruthy();
    oculta.mockRestore();
  });

  it('un enlace que no existe no dice nada más', async () => {
    abrir('/c/9-otro');
    expect(await screen.findByText('Este enlace no abre ninguna carta')).toBeTruthy();
  });

  it('sin turno abierto deja ver la carta y no deja pedir', async () => {
    const { usuario } = abrir('/c/1-mesa', { recibe_pedidos: false });
    expect(await screen.findByText(/Ahora no se reciben pedidos desde aquí/)).toBeTruthy();
    await usuario.click(await screen.findByRole('button', { name: /Chicha/ }));
    expect(screen.queryByRole('button', { name: /^Agregar/ })).toBeNull();
  });

  it('no deja agregar hasta completar lo obligatorio', async () => {
    const { usuario } = abrir('/c/1-mesa');
    await usuario.click(await screen.findByRole('button', { name: /Lomo saltado/ }));
    expect(screen.getByRole<HTMLButtonElement>('button', { name: 'Elige término' }).disabled).toBe(
      true,
    );
    await usuario.click(screen.getByRole('radio', { name: /Jugoso/ }));
    await usuario.click(screen.getByRole('checkbox', { name: /Huevo/ }));
    expect(screen.getByRole('button', { name: /^Agregar S\/.38\.00/ })).toBeTruthy();
  });
});

describe('pedir', () => {
  it('desde la mesa no pide datos personales y lleva al seguimiento', async () => {
    const { usuario, envios } = abrir('/c/1-mesa');
    await agregarChicha(usuario);
    expect(screen.queryByLabelText('Tu nombre')).toBeNull();
    expect(screen.getByText(/se suma 10.% en la cuenta/)).toBeTruthy();
    await usuario.click(screen.getByRole('button', { name: /^Pedir S\// }));
    expect(await screen.findByText('Esperando confirmación')).toBeTruthy();
    expect(envios[0]?.cuerpo).toEqual({
      canal: 'qr_mesa',
      lineas: [{ producto_id: 2, cantidad: 1, opciones: [], nota: null }],
      nota: null,
      total_cent: 800,
    });
  });

  it('si se cae al enviar, el reintento lleva la misma clave', async () => {
    const { usuario, envios } = abrir('/c/1-mesa', {}, (_, veces) =>
      veces === 1
        ? json({ title: 'Algo falló', codigo: 'error_interno', detalle: 'Prueba de nuevo.' }, 500)
        : undefined,
    );
    await agregarChicha(usuario);
    await usuario.click(screen.getByRole('button', { name: /^Pedir S\// }));
    expect((await screen.findByRole('alert')).textContent).toContain('Prueba de nuevo.');
    await usuario.click(screen.getByRole('button', { name: /^Pedir S\// }));
    expect(await screen.findByText('Esperando confirmación')).toBeTruthy();
    expect(envios).toHaveLength(2);
    expect(envios[1]?.clave).toBe(envios[0]?.clave);
  });

  it('si el precio cambió, no lo cobra: pide revisarlo', async () => {
    const { usuario } = abrir('/c/1-mesa', {}, () =>
      json(
        { title: 'El precio cambió', codigo: 'precio_cambio', detalle: 'Revisa el total.' },
        409,
      ),
    );
    await agregarChicha(usuario);
    await usuario.click(screen.getByRole('button', { name: /^Pedir S\// }));
    await usuario.click(await screen.findByRole('button', { name: 'Ver los precios de ahora' }));
    await waitFor(() => {
      expect(screen.queryByRole('dialog')).toBeNull();
    });
    expect(screen.getByRole('button', { name: /Ver mi pedido/ })).toBeTruthy();
  });

  it('el delivery suma envío y bolsa, y exige zona y mínimo', async () => {
    const { usuario, envios } = abrir('/c/1-mesa?pedir=delivery', {
      tipo: 'local',
      mesa: null,
      canales: ['para_llevar', 'delivery'],
      delivery_minimo_cent: 1000,
      zonas: [{ id: 3, nombre: 'Centro', costo_cent: 700 }],
    });
    await agregarChicha(usuario);
    expect(screen.getByRole('button', { name: /^Faltan S\/.2\.00/ })).toBeTruthy();
    await usuario.click(screen.getByRole('button', { name: 'Agregar uno de Chicha' }));
    expect(screen.getByRole('button', { name: 'Elige tu zona' })).toBeTruthy();
    await usuario.click(screen.getByRole('radio', { name: /Centro/ }));
    await usuario.type(screen.getByLabelText('Tu nombre'), 'Lucía');
    await usuario.type(screen.getByLabelText('Teléfono'), '999 000 111');
    await usuario.type(screen.getByLabelText('Dirección'), 'Av. Lima 120');
    expect(screen.getByText(/El pago en línea no está disponible/)).toBeTruthy();
    await usuario.click(screen.getByRole('button', { name: /^Pedir S\/.23\.50/ }));
    await waitFor(() => {
      expect(envios[0]?.cuerpo).toMatchObject({
        canal: 'delivery',
        zona_id: 3,
        telefono: '999000111',
        bolsas: 1,
        total_cent: 2350,
      });
    });
  });

  it('la tablet muestra el número y no guarda el pedido en el equipo', async () => {
    const { usuario } = abrir('/c/1-mesa', {
      tipo: 'autopedido',
      mesa: null,
      canales: ['kiosco'],
    });
    await agregarChicha(usuario);
    await usuario.type(screen.getByLabelText('Tu nombre'), 'Ana');
    await usuario.click(screen.getByRole('button', { name: /^Pedir S\// }));
    expect(await screen.findByText('Paga en caja con este número')).toBeTruthy();
    expect(localStorage.getItem('carta.pedidos.1-mesa')).toBeNull();
    await usuario.click(screen.getByRole('button', { name: 'Hacer otro pedido' }));
    expect(await screen.findByRole('button', { name: /Chicha/ })).toBeTruthy();
    expect(screen.queryByRole('button', { name: /Ver mi pedido/ })).toBeNull();
  });
});

describe('seguimiento, reservas y fila', () => {
  it('cancelar pide confirmación', async () => {
    const { usuario, envios } = abrir('/pedido/1-seguir');
    await usuario.click(await screen.findByRole('button', { name: 'Cancelar pedido' }));
    expect(envios).toHaveLength(0);
    const hoja = screen.getByRole('dialog', { name: '¿Cancelar tu pedido?' });
    await usuario.click(within(hoja).getByRole('button', { name: 'Cancelar pedido' }));
    await waitFor(() => {
      expect(envios[0]?.ruta).toBe('/pedidos/1-seguir/cancelacion');
    });
  });

  it('reserva un ambiente a una hora libre', async () => {
    const { usuario, envios } = abrir(
      '/c/1-mesa/reservar',
      { tipo: 'local', mesa: null, reservas: true },
      undefined,
      {
        '/enlaces/1-mesa/horarios': {
          ambientes: [{ ambiente_id: 5, nombre: 'Terraza', horas: ['19:00', '19:30'] }],
        },
      },
    );
    await usuario.click(await screen.findByRole('radio', { name: '19:30' }));
    await usuario.type(screen.getByLabelText('Tu nombre'), 'Jorge');
    await usuario.type(screen.getByLabelText('Teléfono'), '999000222');
    await usuario.click(screen.getByRole('button', { name: 'Reservar a las 19:30' }));
    await waitFor(() => {
      expect(envios[0]?.cuerpo).toMatchObject({ ambiente_id: 5, hora: '19:30', personas: 2 });
    });
  });

  it('la fila no inventa una espera cuando no hay datos', async () => {
    abrir('/c/1-mesa/fila', { tipo: 'local', mesa: null, fila: true }, undefined, {
      '/enlaces/1-mesa/fila': { esperando: 3, estimado_min: null },
    });
    expect(await screen.findByText(/Todavía no podemos calcular la espera/)).toBeTruthy();
    expect(screen.getByText('Esperan').parentElement?.textContent).toBe('Esperan 3');
  });

  it('la pantalla separa lo que se prepara de lo que está listo', async () => {
    abrir('/listos/1-mesa', { tipo: 'listos', mesa: null, canales: [] }, undefined, {
      '/enlaces/1-mesa/listos': { preparando: ['K1'], listos: ['L2'] },
    });
    const listos = (await screen.findByRole('heading', { name: 'Listos para recoger' }))
      .parentElement as HTMLElement;
    expect(within(listos).getByText('L2')).toBeTruthy();
    expect(within(listos).queryByText('K1')).toBeNull();
  });
});
