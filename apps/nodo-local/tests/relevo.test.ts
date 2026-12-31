import { randomUUID } from 'node:crypto';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import type { Comanda, Cuenta } from '../src/tipos.ts';
import {
  ANA,
  BARRA,
  BETO,
  CAJERA,
  COCINERO,
  LocalDePrueba,
  PANTALLA,
  PARRILLA,
  claveDe,
  linea,
} from './apoyo/local.ts';

let local: LocalDePrueba;
beforeEach(async () => {
  local = await new LocalDePrueba().abrir();
});
afterEach(() => local.cerrar());

const EN_CAJA = { equipo: 'caja', usuario: CAJERA } as const;
const abiertas = async (): Promise<Cuenta[]> =>
  (await local.pedir('/cuentas'))['cuentas'] as Cuenta[];

describe('dos mozos sobre la misma mesa', () => {
  const abrir = (usuario: number, nombre: string) =>
    local.operar(
      'abrir_cuenta',
      randomUUID(),
      { canal: 'salon', mesa_id: 105, dia_operativo: '2026-12-31', lineas: [linea({ nombre })] },
      { usuario },
    );

  it('abren a la vez y queda una sola cuenta con todo', async () => {
    const [una, otra] = await Promise.all([abrir(ANA, 'Anticucho'), abrir(BETO, 'Chicha')]);
    expect(una.cuenta.venta_id).toBe(otra.cuenta.venta_id);
    const [cuenta, ...resto] = await abiertas();
    expect(resto).toEqual([]);
    expect(cuenta?.lineas.map(({ nombre }) => nombre).sort()).toEqual(['Anticucho', 'Chicha']);
    expect(cuenta?.lineas.map(({ agregado_por }) => agregado_por).sort()).toEqual([ANA, BETO]);
  });

  it('veinte agregados a la vez no pierden ninguno', async () => {
    const { venta_id } = await local.mesaCon([]);
    await Promise.all(
      Array.from({ length: 20 }, (_, i) =>
        local.operar(
          'agregar_linea',
          venta_id,
          { lineas: [linea({ nombre: `Plato ${String(i)}` })] },
          { usuario: i % 2 ? ANA : BETO },
        ),
      ),
    );
    expect((await abiertas())[0]?.lineas).toHaveLength(20);
  });

  it('cambiar la misma línea con una versión vieja no pisa al otro', async () => {
    const cuenta = await local.mesaCon([{}]);
    const cambio = (cantidad_mil: number, usuario: number) =>
      local.operar(
        'cambiar_linea',
        cuenta.venta_id,
        { version: cuenta.version, linea_id: cuenta.lineas[0]?.id, cantidad_mil },
        { usuario },
      );
    const respuestas = await Promise.all([cambio(2000, ANA), cambio(3000, BETO)]);
    expect(respuestas.map(({ estado }) => estado).sort()).toEqual([200, 409]);
    const rechazo = respuestas.find(({ estado }) => estado === 409);
    expect(rechazo).toMatchObject({
      codigo: 'cuenta_cambio',
      cuenta: { version: cuenta.version + 1 },
    });
  });
});

describe('repetidos', () => {
  it('la misma operación cinco veces se aplica una', async () => {
    const { venta_id } = await local.mesaCon([]);
    const uuid = randomUUID();
    const datos = { lineas: [linea()] };
    for (let i = 0; i < 5; i++)
      expect((await local.operar('agregar_linea', venta_id, datos, { uuid })).estado).toBe(200);
    expect((await abiertas())[0]?.lineas).toHaveLength(1);
    await local.reiniciar();
    await local.operar('agregar_linea', venta_id, datos, { uuid });
    expect((await abiertas())[0]?.lineas).toHaveLength(1);
  });

  it('el mismo identificador con otros datos se rechaza', async () => {
    const { venta_id } = await local.mesaCon([]);
    const uuid = randomUUID();
    await local.operar('agregar_linea', venta_id, { lineas: [linea()] }, { uuid });
    expect(
      await local.operar('agregar_linea', venta_id, { lineas: [linea()] }, { uuid }),
    ).toMatchObject({ estado: 409, codigo: 'operacion_reutilizada' });
  });

  it('repetir el envío de la tanda no saca otra comanda', async () => {
    const cuenta = await local.mesaCon([{}]);
    const uuid = randomUUID();
    const primera = await local.enviarTodo(cuenta, uuid);
    const segunda = await local.enviarTodo(cuenta, uuid);
    expect(segunda.comandas.map(({ comanda_id }) => comanda_id)).toEqual(
      primera.comandas.map(({ comanda_id }) => comanda_id),
    );
    expect(local.parrilla.trabajos).toHaveLength(1);
  });
});

describe('tandas por área', () => {
  it('cada área recibe solo lo suyo y la segunda tanda dice AÑADIDO', async () => {
    const cuenta = await local.mesaCon([
      { nombre: 'Anticucho' },
      { nombre: 'Chicha', area_preparacion_id: BARRA },
      { nombre: 'Agua', area_preparacion_id: null },
    ]);
    const envio = await local.enviarTodo(cuenta);
    expect(envio.comandas).toHaveLength(2);
    expect(envio.cuenta.lineas.every(({ envio: estado }) => estado === 'enviada')).toBe(true);
    expect(local.parrilla.papel).toContain('Anticucho');
    expect(local.parrilla.papel).not.toContain('Chicha');
    expect(local.barra.papel).not.toContain('Anticucho');
    const { cuenta: conMas } = await local.operar('agregar_linea', cuenta.venta_id, {
      lineas: [linea({ nombre: 'Mollejas' })],
    });
    const segunda = await local.enviarTodo(conMas);
    expect(segunda.comandas).toMatchObject([{ tanda: 2, es_anadido: true }]);
    expect(local.parrilla.trabajos[1]).toContain('A\xa5ADIDO');
    expect(local.parrilla.trabajos[1]).not.toContain('Anticucho');
  });

  it('no se marca enviada hasta que sale, y se resuelve por otra impresora', async () => {
    await local.parrilla.apagar();
    const cuenta = await local.mesaCon([{}, { nombre: 'Chicha', area_preparacion_id: BARRA }]);
    const envio = await local.enviarTodo(cuenta);
    expect(envio.estado).toBe(200);
    expect(envio.cuenta.lineas.map(({ envio: estado }) => estado)).toEqual(['en_envio', 'enviada']);
    const fallo = envio.comandas.find(({ trabajo }) => trabajo?.estado === 'error');
    expect(fallo).toMatchObject({
      recibida_en: null,
      trabajo: { codigo: 'impresora_sin_respuesta' },
    });
    await local.pedir(`/trabajos/${String(fallo?.trabajo?.trabajo_id)}/reintento`, {
      cuerpo: { impresora_id: 2 },
    });
    expect((await abiertas())[0]?.lineas.map(({ envio: estado }) => estado)).toEqual([
      'enviada',
      'enviada',
    ]);
    expect(local.barra.papel).toContain('Parrilla');
  });

  it('un área sin impresora ni pantalla lo dice y no envía nada', async () => {
    local.nodo.almacen.guardarConfiguracion({ ...local.configuracion, impresoras: [] });
    const cuenta = await local.mesaCon([{}]);
    expect(await local.enviarTodo(cuenta)).toMatchObject({
      estado: 409,
      codigo: 'area_sin_salida',
      cuenta: { lineas: [{ envio: 'sin_enviar' }] },
    });
  });

  it('anular algo enviado imprime ANULACIÓN y se puede cobrar el resto', async () => {
    const cuenta = await local.mesaCon([{ cantidad_mil: 3000 }]);
    await local.enviarTodo(cuenta);
    const datos = {
      anulacion_id: randomUUID(),
      linea_id: cuenta.lineas[0]?.id,
      cantidad_mil: 1000,
      causa: 'cliente_cambio',
    };
    expect((await local.operar('anular_linea', cuenta.venta_id, datos)).estado).toBe(422);
    const hecho = await local.operar('anular_linea', cuenta.venta_id, {
      ...datos,
      autorizacion_id: randomUUID(),
    });
    expect(hecho).toMatchObject({
      estado: 200,
      cuenta: { lineas: [{ cantidad_anulada_mil: 1000 }], anulaciones: [{ cantidad_mil: 1000 }] },
    });
    expect(local.parrilla.trabajos[1]).toContain('ANULACI\xe0N');
    const demasiado = {
      ...datos,
      anulacion_id: randomUUID(),
      autorizacion_id: randomUUID(),
      cantidad_mil: 3000,
    };
    expect((await local.operar('anular_linea', cuenta.venta_id, demasiado)).estado).toBe(422);
  });

  it('lo enviado no se cambia ni se quita', async () => {
    const cuenta = await local.mesaCon([{}]);
    const { cuenta: enviada } = await local.enviarTodo(cuenta);
    const linea_id = cuenta.lineas[0]?.id;
    expect(await local.operar('quitar_linea', cuenta.venta_id, { linea_id })).toMatchObject({
      estado: 409,
      codigo: 'linea_enviada',
    });
    expect(
      await local.operar('cambiar_linea', cuenta.venta_id, {
        linea_id,
        version: enviada.version,
        cantidad_mil: 5000,
      }),
    ).toMatchObject({ codigo: 'linea_enviada' });
  });
});

describe('combos', () => {
  const componente = (texto: string, area_preparacion_id: number | null, cantidad_mil = 1000) => ({
    texto,
    cantidad_mil,
    area_preparacion_id,
    modificadores: [],
  });
  const combo = () => ({
    nombre: 'Combo parrillero',
    cantidad_mil: 2000,
    nota: 'sin sal',
    componentes: [
      { ...componente('Anticucho', null, 3000), modificadores: ['bien cocido'] },
      componente('Chicha', BARRA),
    ],
  });
  const envios = async () => (await abiertas())[0]?.lineas.map(({ envio }) => envio);

  it('cada componente va a su área con su cantidad y la nota llega a todas', async () => {
    const envio = await local.enviarTodo(await local.mesaCon([combo()]));
    expect(
      envio.comandas.map(({ items, ...comanda }) => [comanda.area_preparacion_id, items]),
    ).toEqual([
      [
        PARRILLA,
        [
          expect.objectContaining({
            texto: 'Anticucho',
            cantidad_mil: 6000,
            modificadores: ['bien cocido', 'sin sal'],
          }),
        ],
      ],
      [
        BARRA,
        [
          expect.objectContaining({
            texto: 'Chicha',
            cantidad_mil: 2000,
            modificadores: ['sin sal'],
          }),
        ],
      ],
    ]);
    expect(local.parrilla.papel).not.toContain('Chicha');
    expect(envio.cuenta.lineas).toMatchObject([{ envio: 'enviada', componentes: [{}, {}] }]);
  });

  it('no queda enviado hasta que lo reciben todas sus áreas', async () => {
    await Promise.all([local.parrilla.apagar(), local.barra.apagar()]);
    const envio = await local.enviarTodo(await local.mesaCon([combo()]));
    expect(envio.cuenta.lineas[0]?.envio).toBe('en_envio');
    const [parrilla, barra] = envio.comandas;
    const porCaja = (id: string | undefined) =>
      local.pedir(`/trabajos/${String(id)}/reintento`, { cuerpo: { impresora_id: 3 } });
    local.nodo.almacen.guardarConfiguracion({
      ...local.configuracion,
      impresoras: local.configuracion.impresoras.map((una) => ({ ...una, uso: 'ambos' })),
    });
    await porCaja(parrilla?.trabajo?.trabajo_id);
    expect(await envios()).toEqual(['en_envio']);
    await porCaja(barra?.trabajo?.trabajo_id);
    expect(await envios()).toEqual(['enviada']);
  });

  it('con una pantalla y una impresora apagada tampoco queda enviado', async () => {
    await local.barra.apagar();
    const componentes = [componente('Ceviche', PANTALLA), componente('Chicha', BARRA)];
    await local.enviarTodo(await local.mesaCon([{ ...combo(), componentes }]));
    expect(await envios()).toEqual(['en_envio']);
  });

  it('anular uno avisa a todas sus áreas y guarda la autorización como llegó', async () => {
    const cuenta = await local.mesaCon([combo()]);
    await local.enviarTodo(cuenta);
    const autorizacion = { id: randomUUID(), accion: 'venta.anular_item' };
    const hecho = await local.operar('anular_linea', cuenta.venta_id, {
      anulacion_id: randomUUID(),
      linea_id: cuenta.lineas[0]?.id,
      cantidad_mil: 1000,
      causa: 'demora',
      autorizacion_id: autorizacion.id,
      autorizacion,
    });
    expect(hecho.cuenta.anulaciones).toMatchObject([{ autorizacion }]);
    expect(
      hecho.comandas.map(({ es_anulacion, items }) => [es_anulacion, items[0]?.cantidad_mil]),
    ).toEqual([
      [true, 3000],
      [true, 1000],
    ]);
    expect(local.barra.trabajos[1]).toContain('ANULACI\xe0N');
  });

  it('rechaza componentes dañados o cantidades imposibles', async () => {
    const abrirCon = (cambios: object) =>
      local.operar('abrir_cuenta', randomUUID(), {
        canal: 'mostrador',
        dia_operativo: '2026-12-31',
        lineas: [{ ...linea(combo()), ...cambios }],
      });
    expect((await abrirCon({ componentes: [{ texto: 'Chicha' }] })).estado).toBe(422);
    expect((await abrirCon({ cantidad_mil: 900_000_000 })).estado).toBe(422);
  });
});

describe('cobro', () => {
  it('mientras una caja cobra nadie más la toca y al cerrar deja libre la mesa', async () => {
    const cuenta = await local.mesaCon([{}]);
    const tomada = await local.operar(
      'tomar_para_cobro',
      cuenta.venta_id,
      { version: cuenta.version },
      EN_CAJA,
    );
    expect(tomada.cuenta).toMatchObject({
      estado: 'en_cobro',
      en_cobro: { dispositivo_id: 'equipo-caja' },
    });
    expect(
      await local.operar('agregar_linea', cuenta.venta_id, { lineas: [linea()] }),
    ).toMatchObject({ estado: 409, codigo: 'cuenta_en_cobro' });
    const otraCaja = { equipo: 'caja2', usuario: CAJERA } as const;
    expect(
      await local.operar(
        'tomar_para_cobro',
        cuenta.venta_id,
        { version: tomada.cuenta.version },
        otraCaja,
      ),
    ).toMatchObject({ codigo: 'cuenta_en_cobro' });
    expect(
      await local.operar(
        'cerrar_por_cobro',
        cuenta.venta_id,
        { cobrada_en: '2026-12-31T21:00:00-05:00' },
        otraCaja,
      ),
    ).toMatchObject({ codigo: 'cuenta_en_cobro' });
    expect(
      (
        await local.operar(
          'cerrar_por_cobro',
          cuenta.venta_id,
          { cobrada_en: '2026-12-31T21:00:00-05:00' },
          EN_CAJA,
        )
      ).cuenta.estado,
    ).toBe('cobrada');
    expect(await abiertas()).toEqual([]);
    expect(
      await local.operar('agregar_linea', cuenta.venta_id, { lineas: [linea()] }),
    ).toMatchObject({ estado: 409, codigo: 'cuenta_cerrada' });
    expect((await local.mesaCon([{}])).venta_id).not.toBe(cuenta.venta_id);
  });

  it('una caja puede recuperar la cuenta de otra que se apagó', async () => {
    const cuenta = await local.mesaCon([{}]);
    await local.operar('tomar_para_cobro', cuenta.venta_id, { version: cuenta.version }, EN_CAJA);
    const tomada = await local.operar(
      'tomar_para_cobro',
      cuenta.venta_id,
      { version: cuenta.version + 1, forzar: true },
      { equipo: 'caja2', usuario: CAJERA },
    );
    expect(tomada.cuenta.en_cobro?.dispositivo_id).toBe('equipo-caja2');
  });

  it('un equipo de mozo no toma cuentas para cobrar', async () => {
    const cuenta = await local.mesaCon([{}]);
    expect(
      await local.operar(
        'tomar_para_cobro',
        cuenta.venta_id,
        { version: cuenta.version },
        { usuario: CAJERA },
      ),
    ).toMatchObject({ estado: 403, codigo: 'equipo_no_puede' });
  });
});

describe('mover cuentas', () => {
  it('une dos mesas y ambas quedan ocupadas por la misma cuenta', async () => {
    const cinco = await local.mesaCon([{}]);
    const seis = await local.mesaCon([{}], 106);
    const unida = await local.operar('unir_mesas', cinco.venta_id, {
      version: cinco.version,
      cuentas: [{ venta_id: seis.venta_id, version: seis.version }],
    });
    expect(unida.cuenta).toMatchObject({ mesas_unidas: [106], lineas: [{}, {}] });
    expect((await local.mesaCon([{}], 106)).venta_id).toBe(cinco.venta_id);
  });

  it('divide por cantidad sin perder ni duplicar', async () => {
    const cuenta = await local.mesaCon([{ cantidad_mil: 3000 }, { nombre: 'Chicha' }]);
    const datos = {
      version: cuenta.version,
      nueva_venta_id: randomUUID(),
      lineas: [
        { linea_id: cuenta.lineas[0]?.id, cantidad_mil: 1000, nueva_linea_id: randomUUID() },
      ],
    };
    const { cuenta: queda, nueva } = await local.operar('dividir', cuenta.venta_id, datos);
    expect(queda.lineas.map(({ cantidad_mil }) => cantidad_mil)).toEqual([2000, 1000]);
    expect(nueva).toMatchObject({
      venta_id: datos.nueva_venta_id,
      mesa_id: 105,
      lineas: [{ cantidad_mil: 1000, nombre: 'Anticucho' }],
    });
    expect(await abiertas()).toHaveLength(2);
  });

  it('dividir todo o más de lo que hay se rechaza', async () => {
    const cuenta = await local.mesaCon([{}]);
    const dividir = (cantidad_mil: number) =>
      local.operar('dividir', cuenta.venta_id, {
        version: cuenta.version,
        nueva_venta_id: randomUUID(),
        lineas: [{ linea_id: cuenta.lineas[0]?.id, cantidad_mil, nueva_linea_id: randomUUID() }],
      });
    expect((await dividir(1000)).estado).toBe(422);
    expect((await dividir(2000)).estado).toBe(422);
  });

  it('transferir avisa a cocina la mesa nueva y no pisa una ocupada', async () => {
    const cuenta = await local.mesaCon([{ area_preparacion_id: PANTALLA }]);
    await local.enviarTodo(cuenta);
    await local.operar('transferir', cuenta.venta_id, { mesa_id: 106 });
    expect((await local.pedir('/comandas'))['comandas']).toMatchObject([{ mesa_texto: 'Mesa 6' }]);
    const otra = await local.mesaCon([{}]);
    expect(await local.operar('transferir', otra.venta_id, { mesa_id: 106 })).toMatchObject({
      estado: 409,
      codigo: 'mesa_ocupada',
    });
  });

  it('las cuentas sin mesa reciben número de pedido por día', async () => {
    const abrir = (dia_operativo: string) =>
      local.operar('abrir_cuenta', randomUUID(), {
        canal: 'para_llevar',
        dia_operativo,
        lineas: [linea()],
      });
    expect((await abrir('2026-12-31')).cuenta.numero_pedido).toBe(1);
    expect((await abrir('2026-12-31')).cuenta.numero_pedido).toBe(2);
    expect((await abrir('2027-01-01')).cuenta.numero_pedido).toBe(1);
  });
});

describe('cocina y avisos en vivo', () => {
  const EN_COCINA = { equipo: 'cocina', usuario: COCINERO } as const;
  const avanzar = (comanda_id: string, estado: string) =>
    local.pedir(`/comandas/${comanda_id}/estado`, {
      ...EN_COCINA,
      cuerpo: { estado, ocurrido_en: '2026-12-31T20:30:00-05:00' },
    });

  it('la pantalla recibe, avanza y el mozo se entera al instante', async () => {
    const cuenta = await local.mesaCon([{ area_preparacion_id: PANTALLA }]);
    const { comandas } = await local.enviarTodo(cuenta);
    const id = String(comandas[0]?.comanda_id);
    expect(comandas[0]).toMatchObject({ trabajo: null, estado: 'recibido' });
    const { ultimo_aviso } = await local.pedir('/comandas', EN_COCINA);
    const espera = local.pedir(`/avisos?desde=${String(ultimo_aviso)}&espera=20`);
    await new Promise((listo) => setTimeout(listo, 50));
    await avanzar(id, 'listo');
    const { avisos } = await espera;
    expect(avisos).toMatchObject([
      { tipo: 'comanda' },
      { tipo: 'comanda_lista', comanda: { mozo_id: ANA, estado: 'listo' } },
    ]);
    expect(await avanzar(id, 'en_preparacion')).toMatchObject({
      estado: 409,
      codigo: 'estado_anterior',
    });
    await avanzar(id, 'entregado');
    expect((await local.pedir('/comandas'))['comandas'] as Comanda[]).toEqual([]);
  });

  it('sin novedades responde vacío y un número desconocido pide recargar', async () => {
    expect(await local.pedir('/avisos?desde=0&espera=0')).toMatchObject({
      ultimo: 0,
      recargar: false,
      avisos: [],
    });
    expect(await local.pedir('/avisos?desde=99&espera=0')).toMatchObject({ recargar: true });
  });
});

describe('quién entra', () => {
  it('rechaza equipos desconocidos, el token original y personas ajenas', async () => {
    const con = (clave: string) =>
      local.pedir('/cuentas', { cabeceras: { Authorization: `Bearer ${clave}` } });
    expect(await con(claveDe('otro'))).toMatchObject({ estado: 401, codigo: 'no_autorizado' });
    expect((await con('token-mozo')).estado).toBe(401);
    expect(await local.operar('abrir_cuenta', randomUUID(), {}, { usuario: 999 })).toMatchObject({
      estado: 403,
      codigo: 'persona_no_valida',
    });
    expect(
      await local.operar('abrir_cuenta', randomUUID(), {}, { usuario: COCINERO }),
    ).toMatchObject({ estado: 403, codigo: 'sin_capacidad' });
  });

  it('un equipo retirado deja de entrar con la siguiente lista', async () => {
    local.nodo.almacen.guardarConfiguracion({ ...local.configuracion, dispositivos: [] });
    expect((await local.pedir('/cuentas')).estado).toBe(401);
  });

  it('solo acepta páginas de la app y responde al permiso de red local', async () => {
    expect(
      await local.pedir('/salud', { cabeceras: { Origin: 'https://malo.com' } }),
    ).toMatchObject({ estado: 403, codigo: 'origen_no_permitido' });
    const previa = await fetch(`${local.url}/cuentas`, {
      method: 'OPTIONS',
      headers: {
        Origin: 'https://pos.cartacloud.com',
        'Access-Control-Request-Method': 'POST',
        'Access-Control-Request-Private-Network': 'true',
      },
    });
    expect(previa.status).toBe(204);
    expect(previa.headers.get('access-control-allow-origin')).toBe('https://pos.cartacloud.com');
    expect(previa.headers.get('access-control-allow-private-network')).toBe('true');
  });

  it('datos dañados responden con un error claro', async () => {
    expect(await local.operar('agregar_linea', randomUUID(), { lineas: [linea()] })).toMatchObject({
      estado: 404,
    });
    expect(await local.pedir('/cuentas/operaciones', { cuerpo: { tipo: 'cobrar' } })).toMatchObject(
      { estado: 422, codigo: 'datos_invalidos' },
    );
    const cuenta = await local.mesaCon([]);
    expect(
      (
        await local.operar('agregar_linea', cuenta.venta_id, {
          lineas: [linea({ precio_cent: 1.5 })],
        })
      ).estado,
    ).toBe(422);
  });
});
