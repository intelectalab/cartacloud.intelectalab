import { randomUUID } from 'node:crypto';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { CAJERA, LocalDePrueba } from './apoyo/local.ts';

let local: LocalDePrueba;
beforeEach(async () => {
  local = await new LocalDePrueba().abrir();
});
afterEach(() => local.cerrar());

const precuenta = {
  encabezado: ['La Peña'],
  cuenta: 'Mesa 5',
  atendio: 'Ana',
  hora: '2026-12-31T20:15:00-05:00',
  lineas: [{ cantidad_mil: 2000, texto: 'Anticucho', detalle: ['Sin ají'], importe_cent: 5000 }],
  subtotales: [{ texto: 'Consumo', importe_cent: 5000 }],
  total_cent: 5000,
};
const imprimir = (cambios: object = {}) =>
  local.pedir('/imprimir', {
    equipo: 'caja',
    usuario: CAJERA,
    cuerpo: {
      trabajo_id: randomUUID(),
      impresora_id: 3,
      tipo: 'precuenta',
      documento: precuenta,
      ...cambios,
    },
  });

describe('no imprimir dos veces', () => {
  it('repetir el mismo trabajo no saca otro papel', async () => {
    const trabajo_id = randomUUID();
    expect((await imprimir({ trabajo_id })).estado).toBe(200);
    expect((await imprimir({ trabajo_id })).estado).toBe(200);
    expect(local.caja.trabajos).toHaveLength(1);
  });

  it('cinco envíos a la vez del mismo trabajo sacan un papel', async () => {
    const trabajo_id = randomUUID();
    local.caja.demoraMs = 60;
    const respuestas = await Promise.all(Array.from({ length: 5 }, () => imprimir({ trabajo_id })));
    expect(respuestas.map(({ estado }) => estado)).toEqual([200, 200, 200, 200, 200]);
    expect(local.caja.trabajos).toHaveLength(1);
  });

  it('sigue recordándolo después de reiniciar', async () => {
    const trabajo_id = randomUUID();
    await imprimir({ trabajo_id });
    await local.reiniciar();
    expect((await imprimir({ trabajo_id })).estado).toBe(200);
    expect(local.caja.trabajos).toHaveLength(1);
  });

  it('el mismo identificador con otro contenido se rechaza', async () => {
    const trabajo_id = randomUUID();
    await imprimir({ trabajo_id });
    const otra = await imprimir({ trabajo_id, documento: { ...precuenta, total_cent: 1 } });
    expect(otra).toMatchObject({ estado: 409, codigo: 'trabajo_reutilizado' });
  });

  it('si se corta a mitad queda en duda y no se repite sin confirmar', async () => {
    const trabajo_id = randomUUID();
    local.caja.conducta = 'corta_a_mitad';
    expect(await imprimir({ trabajo_id })).toMatchObject({
      estado: 409,
      codigo: 'impresion_incierta',
    });
    local.caja.conducta = 'normal';
    local.caja.trabajos = [];
    expect(await imprimir({ trabajo_id })).toMatchObject({
      estado: 409,
      codigo: 'impresion_incierta',
    });
    expect(local.caja.trabajos).toHaveLength(0);
    const reintento = (cuerpo: object) =>
      local.pedir(`/trabajos/${trabajo_id}/reintento`, { equipo: 'caja', usuario: CAJERA, cuerpo });
    expect((await reintento({})).estado).toBe(409);
    expect((await reintento({ no_salio: true })).estado).toBe(200);
    expect(local.caja.trabajos).toHaveLength(1);
  });

  it('en duda se puede dar por impresa sin sacar papel', async () => {
    const trabajo_id = randomUUID();
    local.caja.conducta = 'corta_a_mitad';
    await imprimir({ trabajo_id });
    local.caja.conducta = 'normal';
    local.caja.trabajos = [];
    const respuesta = await local.pedir(`/trabajos/${trabajo_id}/reintento`, {
      cuerpo: { ya_salio: true },
    });
    expect(respuesta).toMatchObject({ estado: 200, trabajo: { estado: 'impreso' } });
    expect(local.caja.trabajos).toHaveLength(0);
  });

  it('dos trabajos a la misma impresora no se mezclan', async () => {
    local.caja.demoraMs = 40;
    await Promise.all([imprimir(), imprimir(), imprimir()]);
    expect(local.caja.trabajos).toHaveLength(3);
  });
});

describe('errores visibles', () => {
  it('con la impresora apagada avisa, queda en la lista y sale por otra', async () => {
    await local.caja.apagar();
    const trabajo_id = randomUUID();
    const fallo = await imprimir({ trabajo_id });
    expect(fallo).toMatchObject({
      estado: 502,
      codigo: 'impresora_sin_respuesta',
      trabajo: { estado: 'error' },
    });
    expect(fallo['detalle']).toContain('Caja');
    expect((await local.pedir('/trabajos'))['trabajos']).toMatchObject([
      { trabajo_id, estado: 'error' },
    ]);
    const otra = await local.pedir(`/trabajos/${trabajo_id}/reintento`, {
      cuerpo: { impresora_id: 2 },
    });
    expect(otra).toMatchObject({ estado: 200, trabajo: { impresora: 'Barra', intentos: 2 } });
    expect(local.barra.papel).toContain('Mesa 5');
    expect((await local.pedir('/trabajos'))['trabajos']).toEqual([]);
  });

  it.each([
    ['sin_papel', 'impresora_sin_papel'],
    ['abierta', 'impresora_abierta'],
  ] as const)('%s se detecta antes de enviar', async (conducta, codigo) => {
    local.caja.conducta = conducta;
    expect(await imprimir()).toMatchObject({ estado: 502, codigo });
    expect(local.caja.trabajos).toHaveLength(0);
  });

  it('una impresora que no informa su estado igual imprime', async () => {
    local.caja.conducta = 'muda';
    expect((await imprimir()).estado).toBe(200);
    await expect.poll(() => local.caja.trabajos.length).toBe(1);
  });

  it('lo que quedó en cola al apagarse aparece como error, no se pierde', async () => {
    local.caja.demoraMs = 5000;
    const espera = imprimir().catch(() => null);
    await expect.poll(() => local.nodo.almacen.trabajosPor('imprimiendo').length).toBe(1);
    const segundo = imprimir().catch(() => null);
    await expect.poll(() => local.nodo.almacen.trabajosPor('en_cola').length).toBe(1);
    await local.reiniciar();
    await Promise.all([espera, segundo]);
    const { trabajos } = await local.pedir('/trabajos');
    expect((trabajos as { estado: string }[]).map(({ estado }) => estado).sort()).toEqual([
      'error',
      'incierto',
    ]);
  });
});

describe('papel', () => {
  it('la comanda va con cantidad, modificadores, mesa, mozo y tanda', async () => {
    const cuenta = await local.mesaCon([
      {
        cantidad_mil: 2000,
        nota: 'bien cocido',
        modificadores: [{ modificador_id: 1, nombre: 'Sin ají', precio_cent: 0 }],
      },
    ]);
    await local.enviarTodo(cuenta);
    const papel = local.parrilla.papel;
    for (const texto of [
      'Parrilla',
      'Mesa 5',
      'Ana',
      '20:15',
      'Tanda 1',
      '2 Anticucho',
      'Sin aj\xa1',
      'bien cocido',
    ]) {
      expect(papel).toContain(texto);
    }
    expect(papel).not.toContain('A\xa5ADIDO');
  });

  it('nadie puede meter órdenes de impresora en una nota', async () => {
    const cuenta = await local.mesaCon([{ nota: 'x\x1bp\x00\x19\xfa' }]);
    await local.enviarTodo(cuenta);
    expect(local.parrilla.papel).not.toContain('\x1bp');
  });

  it.each([
    [3, 48],
    [2, 32],
  ])('la impresora %i no pasa de %i columnas', async (impresora_id, columnas) => {
    const larga = {
      cantidad_mil: 1000,
      texto: 'Parrilla familiar con guarniciones y ensalada de la casa',
      detalle: ['Con chimichurri de la casa y papas nativas doradas'],
      importe_cent: 12_345_678,
    };
    await imprimir({ impresora_id, documento: { ...precuenta, lineas: [larga] } });
    const papel = (impresora_id === 3 ? local.caja : local.barra).papel;
    const limpio = papel.replace(/\x1d!.|\x1b[@atE].?|\x1dV../gs, '');
    expect(Math.max(...limpio.split('\n').map((renglon) => renglon.length))).toBeLessThanOrEqual(
      columnas,
    );
    expect(limpio).toContain('123,456.78');
  });

  const comprobante = {
    encabezado: ['La Peña', 'RUC 20123456789'],
    tipo: '03',
    serie: 'B001',
    correlativo: 12,
    emitido_en: '2026-12-31T23:50:00-05:00',
    cliente: null,
    lineas: precuenta.lineas,
    subtotales: [{ texto: 'IGV', importe_cent: 475 }],
    total_cent: 5000,
    qr: '20123456789|03|B001|12',
    valor_resumen: null,
  };

  it('el comprobante lleva número, fecha del local, código QR y abre el cajón', async () => {
    const respuesta = await imprimir({
      tipo: 'comprobante',
      documento: comprobante,
      abrir_cajon: true,
    });
    expect(respuesta.estado).toBe(200);
    for (const texto of [
      'Boleta de venta',
      'B001-00000012',
      '31/12/2026 23:50',
      '20123456789|03|B001|12',
      '\x1bp\x00',
    ]) {
      expect(local.caja.papel).toContain(texto);
    }
  });

  it('el parámetro puede bloquear un comprobante sin firma', async () => {
    local.nodo.almacen.guardarConfiguracion({
      ...local.configuracion,
      comprobante_sin_firma: 'bloqueado',
    });
    expect(await imprimir({ tipo: 'comprobante', documento: comprobante })).toMatchObject({
      estado: 409,
      codigo: 'comprobante_sin_firma',
    });
    expect(
      (
        await imprimir({
          tipo: 'comprobante',
          documento: { ...comprobante, valor_resumen: 'abc=' },
        })
      ).estado,
    ).toBe(200);
  });

  it('abrir el cajón sin venta exige su permiso o una autorización', async () => {
    const abrir = (otros: object) =>
      imprimir({ tipo: 'abrir_cajon', documento: undefined, ...otros });
    expect(await abrir({})).toMatchObject({ estado: 403, codigo: 'sin_capacidad' });
    expect((await abrir({ autorizacion_id: randomUUID() })).estado).toBe(200);
    expect((await abrir({ venta_id: randomUUID() })).estado).toBe(200);
    expect(await abrir({ venta_id: randomUUID(), impresora_id: 1 })).toMatchObject({ estado: 422 });
  });
});
