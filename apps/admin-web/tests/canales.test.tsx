import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { createMemoryRouter } from 'react-router';
import { describe, expect, it, vi } from 'vitest';
import { Panel } from '../src/Panel';
import { RUTAS_DEL_PANEL } from '../src/rutas';
import { hoyEnLima } from '../src/util/fechas';
import { SESION } from './accesoDePrueba';
import { ESPERA, PEDIDO } from './canalesDePrueba';
import { apiDePrueba, TODAS_LAS_RUTAS } from './ejemplos';
import { textoVisible, tieneTextoInterno } from './textoVisible';

const TODAS = [...SESION.capacidades, 'mesa.abrir'];

function abrir(ruta: string, capacidades: string[] = TODAS) {
  const api = apiDePrueba(undefined, { sesion: { ...SESION, capacidades } });
  const enrutador = createMemoryRouter(RUTAS_DEL_PANEL, { initialEntries: [ruta] });
  render(
    <Panel
      api={{ cliente: api.cliente, listas: TODAS_LAS_RUTAS }}
      almacen={api.almacen}
      enrutador={enrutador}
    />,
  );
  const enviado = (final: string) =>
    api.peticiones.find(({ metodo, ruta: una }) => metodo === 'POST' && una.endsWith(final));
  return { ...api, enrutador, enviado, usuario: userEvent.setup() };
}

describe('pedidos de la carta', () => {
  it('la fila abre el pedido con lo que se pidió y su total', async () => {
    const { usuario, enrutador, peticiones } = abrir('/canales?local=1');
    await usuario.click(await screen.findByText('Lucía'));
    const dia = hoyEnLima();
    expect(
      peticiones.find(({ ruta }) => ruta === '/v1/pedidos-en-linea')?.parametros,
    ).toMatchObject({
      local_id: '1',
      desde: dia,
      hasta: dia,
    });
    expect(await screen.findByRole('heading', { name: 'Pedido D7' })).toBeTruthy();
    expect(enrutador.state.location.pathname).toBe(`/canales/pedidos/${PEDIDO.id}`);
    expect(screen.getByText('Sin cebolla')).toBeTruthy();
    expect(screen.getByText('Al recibir')).toBeTruthy();
    expect(tieneTextoInterno(textoVisible(document))).toBeNull();
  });

  it('confirmar avanza el pedido y rechazar exige un motivo', async () => {
    const { usuario, enviado, peticiones } = abrir(`/canales/pedidos/${PEDIDO.id}`);
    await usuario.click(await screen.findByRole('button', { name: 'Confirmar' }));
    await waitFor(() => {
      expect(enviado('/estado')?.cuerpo).toEqual({ estado: 'recibido' });
    });
    await usuario.click(await screen.findByRole('button', { name: 'Rechazar' }));
    const dialogo = screen.getByRole('dialog', { name: 'Rechazar el pedido' });
    const rechazar = within(dialogo).getByRole('button', { name: 'Rechazar' });
    expect(rechazar.getAttribute('aria-disabled')).toBe('true');
    await usuario.type(within(dialogo).getByLabelText('Motivo'), 'Cocina cerrada');
    await usuario.click(rechazar);
    await waitFor(() => {
      expect(peticiones.filter(({ metodo }) => metodo === 'POST').at(-1)?.cuerpo).toEqual({
        estado: 'rechazado',
        motivo: 'Cocina cerrada',
      });
    });
  });

  it('asigna quién lleva el delivery', async () => {
    const { usuario, enviado } = abrir(`/canales/pedidos/${PEDIDO.id}`);
    await usuario.click(await screen.findByRole('button', { name: /^Repartidor/ }));
    await usuario.click(screen.getByRole('option', { name: /Memo/ }));
    await waitFor(() => {
      expect(enviado('/repartidor')?.cuerpo).toEqual({ repartidor_id: 9 });
    });
  });

  it('cada persona ve solo las secciones que le tocan', async () => {
    abrir('/canales?local=1', ['mesa.abrir']);
    const secciones = await screen.findAllByRole('tab');
    expect(secciones.map(({ textContent }) => textContent)).toEqual(['Reservas', 'Fila']);
  });
});

describe('reservas y fila', () => {
  it('confirma una reserva', async () => {
    const { usuario, enviado } = abrir('/canales?local=1&ver=reservas');
    await usuario.click(await screen.findByText('Jorge'));
    await usuario.click(await screen.findByRole('button', { name: 'Confirmar' }));
    await waitFor(() => {
      expect(enviado('/reservas/4/estado')?.cuerpo).toEqual({ estado: 'confirmada' });
    });
  });

  it('agrega un grupo a la fila del local y le avisa', async () => {
    const { usuario, enviado } = abrir('/canales?local=1&ver=fila');
    await usuario.click(await screen.findByRole('button', { name: 'Agregar a la fila' }));
    await usuario.type(screen.getByLabelText('Nombre'), 'Ana');
    await usuario.type(screen.getByLabelText('Personas'), '3');
    await usuario.click(screen.getByRole('button', { name: 'Guardar' }));
    await waitFor(() => {
      expect(enviado('/v1/fila')?.cuerpo).toEqual({
        nombre: 'Ana',
        personas: 3,
        telefono: null,
        local_id: 1,
      });
    });
    await usuario.click(await screen.findByText('Familia Soto'));
    await usuario.click(await screen.findByRole('button', { name: 'Avisar que hay mesa' }));
    await waitFor(() => {
      expect(enviado(`/fila/${ESPERA.id}/aviso`)).toBeTruthy();
    });
  });

  it('cuenta quiénes se fueron', async () => {
    abrir('/canales?local=1&ver=se-fueron');
    expect(await screen.findByText('3 (11 personas)')).toBeTruthy();
    expect(screen.getByText('32 min')).toBeTruthy();
    expect(screen.getByText('20:00')).toBeTruthy();
  });
});

describe('códigos QR', () => {
  it('crea los que faltan y cambia uno con motivo', async () => {
    const { usuario, enviado } = abrir('/configuracion/codigos-qr?local=1');
    await usuario.click(await screen.findByRole('button', { name: 'Crear los que faltan' }));
    await waitFor(() => {
      expect(enviado('/enlaces-publicos')?.cuerpo).toEqual({ local_id: 1 });
    });
    const cambiar = await screen.findAllByRole('button', { name: 'Cambiar código' });
    await usuario.click(cambiar[1] as HTMLElement);
    const dialogo = screen.getByRole('dialog', { name: 'Cambiar el código de Mesa 7' });
    await usuario.type(within(dialogo).getByLabelText('Motivo'), 'Se copió');
    await usuario.click(within(dialogo).getByRole('button', { name: 'Cambiar código' }));
    await waitFor(() => {
      expect(enviado('/enlaces-publicos/2/renovacion')?.cuerpo).toEqual({ motivo: 'Se copió' });
    });
  });

  it('imprime el del local y los de las mesas, sin las pantallas', async () => {
    const imprimir = vi.spyOn(window, 'print').mockImplementation(() => undefined);
    const { usuario } = abrir('/configuracion/codigos-qr/imprimir?local=1');
    expect(await screen.findAllByRole('img', { name: /^Código QR/ })).toHaveLength(2);
    expect(screen.getAllByText('La Picantería')).toHaveLength(2);
    await usuario.click(screen.getByRole('button', { name: 'Imprimir o guardar en PDF' }));
    expect(imprimir).toHaveBeenCalled();
  });
});
