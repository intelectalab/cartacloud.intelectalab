import { spawn } from 'node:child_process';
import { createServer, type IncomingMessage } from 'node:http';
import type { AddressInfo } from 'node:net';
import { fileURLToPath } from 'node:url';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import type { Cuenta } from '../src/tipos.ts';
import { LocalDePrueba } from './apoyo/local.ts';

let local: LocalDePrueba;
beforeEach(async () => {
  local = await new LocalDePrueba().abrir();
});
afterEach(() => local.cerrar());

const abiertas = async (): Promise<Cuenta[]> =>
  (await local.pedir('/cuentas'))['cuentas'] as Cuenta[];

const morir = (...argumentos: string[]) =>
  new Promise<void>((listo, fallo) => {
    const guion = fileURLToPath(new URL('./apoyo/morir-a-mitad.ts', import.meta.url));
    const proceso = spawn(process.execPath, [guion, local.carpeta, ...argumentos], {
      stdio: ['ignore', 'ignore', 'pipe'],
    });
    let errores = '';
    proceso.stderr.on('data', (parte: Buffer) => (errores += parte.toString()));
    proceso.on('exit', (codigo, senal) => {
      if (senal === 'SIGKILL' || (codigo === 1 && errores === '')) listo();
      else fallo(new Error(errores));
    });
  });

describe('corte de luz', () => {
  it.each([
    ['antes', 2],
    ['después', 1],
  ])('si se apaga %s de confirmar quedan %i líneas, nunca a medias', async (modo, quedan) => {
    const cuenta = await local.mesaCon([{}, {}]);
    await local.nodo.detener();
    await morir(cuenta.venta_id, String(cuenta.lineas[0]?.id), modo);
    await local.encender();
    const [recuperada] = await abiertas();
    expect(recuperada?.lineas).toHaveLength(quedan);
    expect(recuperada?.version).toBe(cuenta.version + (quedan === 1 ? 1 : 0));
  });
});

describe('nodo caído', () => {
  it('al apagarse el equipo recibe un fallo y al volver nada se perdió', async () => {
    const cuenta = await local.mesaCon([{}]);
    const { url } = local;
    await local.nodo.detener();
    await expect(fetch(`${url}/salud`)).rejects.toThrow();
    await local.encender();
    expect((await abiertas())[0]?.venta_id).toBe(cuenta.venta_id);
  });

  it('sin registrar no atiende, pero dice por qué', async () => {
    const vacio = new LocalDePrueba();
    await vacio.abrir();
    vacio.nodo.almacen.olvidarConfiguracion();
    expect(await vacio.pedir('/cuentas')).toMatchObject({
      estado: 503,
      codigo: 'nodo_sin_registrar',
    });
    const salud = await (await fetch(`${vacio.url}/salud`)).json();
    expect(salud).toMatchObject({ estado: 'sin_registrar', local_id: null, impresoras: [] });
    await vacio.cerrar();
  });
});

describe('nube', () => {
  const recibidas: { ruta: string; token: string | undefined; cuerpo: Record<string, unknown> }[] =
    [];
  let responder: (ruta: string) => [number, unknown] = () => [200, {}];
  const leer = async (peticion: IncomingMessage) => {
    let texto = '';
    for await (const parte of peticion) texto += String(parte);
    return JSON.parse(texto) as Record<string, unknown>;
  };
  const nube = createServer((peticion, respuesta) => {
    void leer(peticion).then((cuerpo) => {
      const ruta = peticion.url ?? '';
      recibidas.push({ ruta, token: peticion.headers.authorization, cuerpo });
      const [estado, datos] = responder(ruta);
      respuesta
        .writeHead(estado, { 'Content-Type': 'application/json' })
        .end(JSON.stringify(datos));
    });
  });
  const a = (ruta: string) => recibidas.filter((una) => una.ruta === ruta);

  beforeEach(async () => {
    recibidas.length = 0;
    await new Promise<void>((listo) => nube.listen(0, '127.0.0.1', listo));
    responder = (ruta) =>
      ruta === '/v1/nodo/registro'
        ? [201, { nodo_id: 'n1', token: 'nodo_secreto' }]
        : ruta === '/v1/nodo/contacto'
          ? [200, { marca: 'm1', configuracion: local.configuracion, ordenes: [] }]
          : [200, { recibidas: 1 }];
    const { port } = nube.address() as AddressInfo;
    await local.nodo.nube.registrar(`http://127.0.0.1:${String(port)}`, '12-AAAA-BBBB');
  });
  afterEach(() => new Promise((listo) => nube.close(listo)));

  it('se registra, baja la lista de equipos y sube las comandas una vez', async () => {
    await local.nodo.nube.sincronizar();
    expect(a('/v1/nodo/contacto')[0]?.token).toBe('Bearer nodo_secreto');
    const cuenta = await local.mesaCon([{}]);
    await local.enviarTodo(cuenta);
    await local.nodo.nube.sincronizar();
    await local.nodo.nube.sincronizar();
    expect(a('/v1/nodo/comandas')).toHaveLength(1);
    expect(a('/v1/nodo/comandas')[0]?.cuerpo).toMatchObject({
      comandas: [{ venta_id: cuenta.venta_id, tanda: 1, estado: 'recibido' }],
      impresiones: [{ intento: 1, resultado: 'impresa', impresora_id: 1 }],
    });
  });

  it('sin internet guarda las comandas y las sube al volver', async () => {
    const cuenta = await local.mesaCon([{}]);
    await local.enviarTodo(cuenta);
    const bien = responder;
    responder = () => [500, {}];
    await local.nodo.nube.sincronizar();
    expect(await local.pedir('/salud')).toMatchObject({
      nube: 'sin_conexion',
      comandas_por_subir: 1,
    });
    responder = bien;
    await local.reiniciar();
    await local.nodo.nube.sincronizar();
    expect(await local.pedir('/salud')).toMatchObject({ nube: 'conectado', comandas_por_subir: 0 });
  });

  it('una orden de prueba imprime una sola vez y devuelve el resultado', async () => {
    const orden = {
      orden_id: '0d9c5bb1-3f0e-4c55-a3a8-6f3f7f0f9a10',
      tipo: 'probar_impresora',
      impresora_id: 3,
    };
    responder = () => [200, { marca: 'm1', ordenes: [orden] }];
    await local.nodo.nube.sincronizar();
    await local.nodo.nube.sincronizar();
    expect(local.caja.trabajos).toHaveLength(1);
    expect(a('/v1/nodo/contacto').at(-1)?.cuerpo).toMatchObject({
      resultados: [{ orden_id: orden.orden_id, estado: 'impreso' }],
    });
  });

  it('revocado desde el panel deja de atender', async () => {
    responder = () => [403, { codigo: 'nodo_revocado' }];
    await local.nodo.nube.sincronizar();
    expect(await local.pedir('/cuentas')).toMatchObject({ estado: 503, codigo: 'nodo_revocado' });
    expect(await (await fetch(`${local.url}/salud`)).json()).toMatchObject({ estado: 'revocado' });
  });
});
