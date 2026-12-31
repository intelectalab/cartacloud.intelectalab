import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
import { Aplicacion } from '../src/Aplicacion';
import { ProveedorDeAvisos } from '../src/componentes/Avisos';
import { abrirBase } from '../src/datos/base';
import { Tienda } from '../src/estado/tienda';
import { PARAMETROS } from '../src/parametros';
import { crearServidor } from '../src/sincronizacion/api';
import { PIN } from './apoyo/datos';
import { ServidorDePrueba } from './apoyo/servidor';

let tienda: Tienda;
let servidor: ServidorDePrueba;

const boton = (nombre: string | RegExp) => screen.findByRole('button', { name: nombre });
const tocar = async (nombre: string | RegExp) => {
  fireEvent.click(await boton(nombre));
};
const teclear = async (texto: string) => {
  for (const tecla of texto) await tocar(tecla);
};
const escribir = async (nombre: string | RegExp, valor: string) => {
  fireEvent.change(await screen.findByLabelText(nombre), { target: { value: valor } });
};
const mostrar = () =>
  render(
    <ProveedorDeAvisos>
      <Aplicacion tienda={tienda} />
    </ProveedorDeAvisos>,
  );
const enCola = async (tipo: string) =>
  (await tienda.puesto.base.getAll('cola')).filter((operacion) => operacion.tipo === tipo);

async function registrarYEntrar(persona = 'Rosa Quispe') {
  await escribir('Código', 'ABCD-1234');
  await escribir('Nombre del equipo', 'PC de la entrada');
  await tocar('Registrar');
  await tocar(new RegExp(persona));
  await teclear(PIN);
  await tocar('Entrar');
  await boton('Abrir turno');
}
const cortarLaRed = async () => {
  servidor.conRed = false;
  await tienda.motor.sincronizar();
};
async function abrirElTurno() {
  await teclear('50');
  await tocar('Abrir turno');
}
async function contar(efectivo: string) {
  await tocar('Solo el total');
  await escribir('Total en efectivo', efectivo);
  for (const forma of ['Tarjeta', 'Yape', 'Plin', 'Transferencia', 'Tarjeta de regalo']) {
    await escribir(forma, '0');
  }
}

beforeEach(async () => {
  servidor = new ServidorDePrueba();
  servidor.hora = Date.now;
  tienda = new Tienda(
    {
      base: await abrirBase(`pantallas-${crypto.randomUUID()}`),
      ahora: Date.now,
      parametros: PARAMETROS,
    },
    crearServidor(servidor.buscar),
  );
  Object.defineProperty(navigator, 'storage', {
    configurable: true,
    value: { persisted: () => Promise.resolve(true), persist: () => Promise.resolve(true) },
  });
});

describe('las pantallas del punto de venta', () => {
  it('sin red abre el turno, vende en mesa y mostrador, cobra y cierra; al volver sube todo', async () => {
    mostrar();
    await registrarYEntrar();
    await cortarLaRed();
    await abrirElTurno();

    await tocar(/^Mesa 1, Libre/);
    await tocar(/^Chicha morada/);
    await tocar(/^Chicha morada/);
    await screen.findByText('Mesa 1', { selector: 'h1' });
    await waitFor(() => {
      expect(screen.getAllByText('S/ 16.00').length).toBeGreaterThan(0);
    });
    await tocar('Cobrar');
    await tocar('S/ 20');
    await tocar('Terminar cobro');
    await screen.findByText('Entrega el vuelto');
    expect(screen.getByText('S/ 4.00')).toBeTruthy();
    expect(screen.getByText(/B001-00000001/)).toBeTruthy();
    await tocar('Siguiente venta');

    await tocar('Pedidos');
    await tocar('Para comer aquí');
    await tocar(/^Pan artesanal/);
    await tocar('Cobrar');
    await tocar('Yape');
    await tocar('Terminar cobro');
    await screen.findByText(/B001-00000002/);
    await tocar('Siguiente venta');

    expect(await boton(/2 ventas por subir/)).toBeTruthy();
    await tocar('Más opciones');
    await tocar('Cerrar turno');
    await contar('66');
    expect(screen.queryByText('Esperado')).toBeNull();
    await escribir('Yape', '5');
    await tocar('Declarar y cerrar');
    await screen.findByText('Turno cerrado');
    expect(screen.getAllByText('Cuadra')).toHaveLength(2);
    expect(await enCola('turno.cerrar')).toHaveLength(1);

    servidor.conRed = true;
    await tienda.motor.sincronizar();
    expect(await tienda.puesto.base.count('cola')).toBe(0);
    expect(servidor.numeros()).toEqual(['B001-1', 'B001-2']);
    expect(servidor.aplicadas('turno.cerrar')).toHaveLength(1);
  });

  it('dos toques seguidos en un pedido nuevo quedan en una sola cuenta', async () => {
    mostrar();
    await registrarYEntrar();
    await abrirElTurno();
    await tocar('Pedidos');
    await tocar('Para comer aquí');
    const plato = await boton(/^Chicha morada/);
    fireEvent.click(plato);
    fireEvent.click(plato);
    await waitFor(async () => {
      const cuentas = await tienda.puesto.base.getAll('cuentas');
      expect(cuentas.map(({ lineas }) => lineas[0]?.cantidadMil)).toEqual([2000]);
    });
  });

  it('pide las opciones obligatorias y no vende lo agotado', async () => {
    mostrar();
    await registrarYEntrar();
    await abrirElTurno();
    await tocar(/^Mesa 2, Libre/);
    await tocar(/^Arroz con mariscos/);
    await screen.findByText('Arroz con mariscos está agotado');
    await tocar(/^Lomo saltado/);
    await tocar(/^Agregar/);
    await screen.findByText('Falta elegir: Término');
    await tocar(/Con huevo/);
    await escribir('Nota para la cocina', 'Sin cebolla');
    await tocar('Agregar S/ 35.00');
    await screen.findByText('Sin cebolla');
    expect((await tienda.puesto.base.getAll('cuentas'))[0]?.lineas).toHaveLength(1);
  });

  it('un descuento sobre el tope se aplica solo con el PIN de quien puede', async () => {
    mostrar();
    await registrarYEntrar();
    await abrirElTurno();
    await tocar(/^Mesa 1, Libre/);
    await tocar(/^Chicha morada/);
    await tocar('Descuento');
    await teclear('50');
    await tocar('Aplicar');
    await screen.findByText('El descuento pasa tu tope');
    expect(screen.queryByRole('button', { name: /Rosa Quispe/ })).toBeNull();
    await tocar(/Luis Paredes/);
    await teclear(PIN);
    await tocar('Autorizar');
    await waitFor(() => {
      expect(screen.getByText('- S/ 4.00')).toBeTruthy();
    });
  });

  it('un faltante sobre el tope no cierra hasta que alguien lo autoriza', async () => {
    mostrar();
    await registrarYEntrar();
    await abrirElTurno();
    await cortarLaRed();
    await tocar('Más opciones');
    await tocar('Cerrar turno');
    await contar('30');
    await tocar('Declarar y cerrar');
    await screen.findByText('El faltante pasa el tope');
    expect(await enCola('turno.cerrar')).toHaveLength(0);
    await tocar('Autorizar y cerrar');
    await tocar(/Luis Paredes/);
    await teclear(PIN);
    await tocar('Autorizar');
    await screen.findByText('Turno cerrado');
    expect(await enCola('turno.cerrar')).toHaveLength(1);
  });

  it('con una mesa abierta explica por qué no se puede cerrar', async () => {
    mostrar();
    await registrarYEntrar();
    await abrirElTurno();
    await tocar(/^Mesa 3, Libre/);
    await tocar(/^Chicha morada/);
    await boton('Cobrar');
    await tocar('Más opciones');
    await tocar('Cerrar turno');
    await screen.findByText('Antes de cerrar');
    expect(screen.getByText('Mesa 3')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Declarar y cerrar' })).toBeNull();
  });

  it('divide el cobro en partes iguales con un comprobante por persona', async () => {
    mostrar();
    await registrarYEntrar();
    await abrirElTurno();
    await tocar(/^Mesa 1, Libre/);
    await tocar(/^Chicha morada/);
    await tocar('Cobrar');
    await tocar('Más partes');
    await tocar('Yape');
    await tocar('Siguiente parte');
    await tocar('Tarjeta');
    await tocar('Terminar cobro');
    await screen.findByText(/B001-00000001/);
    expect(screen.getByText(/B001-00000002/)).toBeTruthy();
  });

  it('quien no cobra no ve el botón de cobrar', async () => {
    mostrar();
    await registrarYEntrar();
    await abrirElTurno();
    await tocar('Más opciones');
    await tocar('Cambiar de persona');
    await tocar(/Ana Torres/);
    await teclear(PIN);
    await tocar('Entrar');
    await tocar(/^Mesa 1, Libre/);
    await tocar(/^Chicha morada/);
    await boton('Descuento');
    expect(screen.queryByRole('button', { name: 'Cobrar' })).toBeNull();
  });

  it('marca un plato como agotado y desde ese momento no se vende', async () => {
    mostrar();
    await registrarYEntrar();
    await cortarLaRed();
    await abrirElTurno();
    await tocar('Más opciones');
    await tocar('Platos agotados');
    fireEvent.click(await screen.findByRole('switch', { name: 'Chicha morada' }));
    await waitFor(() => {
      expect(
        screen.getByRole('switch', { name: 'Chicha morada' }).getAttribute('aria-checked'),
      ).toBe('false');
    });
    await tocar('Cerrar');
    await tocar(/^Mesa 1, Libre/);
    await tocar(/^Chicha morada/);
    await screen.findByText('Chicha morada está agotado');
    expect(await enCola('agotado.cambiar')).toHaveLength(1);
  });

  it('anula una venta cobrada con motivo y el PIN de quien puede', async () => {
    mostrar();
    await registrarYEntrar();
    await cortarLaRed();
    await abrirElTurno();
    await tocar(/^Mesa 1, Libre/);
    await tocar(/^Chicha morada/);
    await tocar('Cobrar');
    await tocar('S/ 10');
    await tocar('Terminar cobro');
    await tocar('Siguiente venta');
    await tocar('Más opciones');
    await tocar('Ventas cobradas');
    await tocar(/B001-00000001/);
    await tocar('Anular venta');
    await tocar(/^Anular S/);
    await screen.findByText('Escribe el motivo');
    await escribir('Motivo', 'Se cobró a otra mesa');
    await tocar(/^Anular S/);
    await tocar(/Luis Paredes/);
    await teclear(PIN);
    await tocar('Autorizar');
    await screen.findByText('Anulada');
    expect(await enCola('venta.anular')).toHaveLength(1);
  });

  it('una cortesía sobre el tope pide autorización y la cuenta se cierra sin cobro', async () => {
    mostrar();
    await registrarYEntrar();
    await cortarLaRed();
    await abrirElTurno();
    await tocar(/^Mesa 1, Libre/);
    await tocar(/^Lomo saltado/);
    await tocar(/Con huevo/);
    await tocar(/^Agregar S/);
    fireEvent.click(await screen.findByText('Con huevo', { selector: '.lineas small' }));
    await tocar('Cortesía');
    await escribir('Motivo', 'Demora en la cocina');
    await tocar('Invitar');
    await screen.findByText('La cortesía pasa tu tope');
    await tocar(/Luis Paredes/);
    await teclear(PIN);
    await tocar('Autorizar');
    await screen.findByText('Cortesía: Demora en la cocina');
    await tocar('Cobrar');
    await tocar('Cerrar sin cobro');
    await screen.findByText('Cuenta cerrada');
    expect(await enCola('venta.registrar')).toHaveLength(1);
    expect(await enCola('comprobante.emitir')).toHaveLength(0);
  });

  it('marca la entrada con PIN sin abrir la caja', async () => {
    mostrar();
    await escribir('Código', 'ABCD-1234');
    await escribir('Nombre del equipo', 'PC de la entrada');
    await tocar('Registrar');
    await boton('Marcar entrada o salida');
    await cortarLaRed();
    await tocar('Marcar entrada o salida');
    const hoja = await screen.findByRole('dialog');
    fireEvent.click(within(hoja).getByRole('button', { name: /Ana Torres/ }));
    await tocar('Marcar entrada');
    await teclear(PIN);
    await tocar('Marcar entrada');
    await screen.findByText(/^Entrada a las/);
    expect(await enCola('marcacion.registrar')).toHaveLength(1);
  });

  it('un código vencido se explica y no registra nada', async () => {
    mostrar();
    await escribir('Código', 'VIEJO');
    await escribir('Nombre del equipo', 'PC');
    await tocar('Registrar');
    const alerta = await screen.findByRole('alert');
    expect(within(alerta).getByText(/El código ya no sirve/)).toBeTruthy();
  });
});
