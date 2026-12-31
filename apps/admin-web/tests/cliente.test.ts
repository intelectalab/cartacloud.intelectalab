import { describe, expect, it, vi } from 'vitest';
import { crearCliente } from '../src/api/cliente';
import { ClaveDeOperacion } from '../src/api/operacion';
import { ProblemaDeApi } from '../src/api/problema';

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

function preparar(respuesta: () => Response | Promise<Response>, token: string | null = 'abc') {
  const buscar = vi.fn((_direccion: string, _opciones: RequestInit) =>
    Promise.resolve(respuesta()),
  );
  const alPerderSesion = vi.fn();
  const cliente = crearCliente({
    base: 'https://api.prueba',
    obtenerToken: () => token,
    alPerderSesion,
    buscar,
  });
  const ultima = () => {
    const [direccion, opciones] = buscar.mock.calls.at(-1) ?? [];
    return { direccion, opciones, cabeceras: new Headers(opciones?.headers) };
  };
  return { cliente, buscar, ultima, alPerderSesion };
}

const json = (cuerpo: unknown, estado = 200, tipo = 'application/json') =>
  new Response(JSON.stringify(cuerpo), { status: estado, headers: { 'Content-Type': tipo } });

const falla = async (promesa: Promise<unknown>): Promise<ProblemaDeApi> => {
  const error: unknown = await promesa.catch((motivo: unknown) => motivo);
  expect(error).toBeInstanceOf(ProblemaDeApi);
  return error as ProblemaDeApi;
};

describe('cliente de la API', () => {
  it('arma la dirección, omite lo vacío y envía el token', async () => {
    const { cliente, ultima } = preparar(() => json({ ok: true }));
    await cliente.leer('/v1/comprobantes', {
      estado: 'rechazado',
      desde: undefined,
      q: 'ají & sal',
    });
    expect(ultima().direccion).toBe(
      'https://api.prueba/v1/comprobantes?estado=rechazado&q=aj%C3%AD+%26+sal',
    );
    expect(ultima().cabeceras.get('Authorization')).toBe('Bearer abc');
    expect(ultima().cabeceras.get('Accept')).toBe('application/json');
    expect(ultima().cabeceras.has('Idempotency-Key')).toBe(false);
  });

  it('sin token no envía la cabecera', async () => {
    const { cliente, ultima } = preparar(() => json({}), null);
    await cliente.leer('/v1/roles');
    expect(ultima().cabeceras.has('Authorization')).toBe(false);
  });

  it('todo POST lleva la clave que recibe', async () => {
    const { cliente, ultima } = preparar(() => json({ id: 1 }, 201));
    const clave = crypto.randomUUID();
    await expect(cliente.crear('/v1/insumos', { nombre: 'Papa' }, clave)).resolves.toEqual({
      id: 1,
    });
    expect(ultima().opciones?.method).toBe('POST');
    expect(ultima().opciones?.body).toBe('{"nombre":"Papa"}');
    expect(ultima().cabeceras.get('Idempotency-Key')).toBe(clave);
  });

  it('modificar usa PATCH', async () => {
    const { cliente, ultima } = preparar(() => json({ id: 1 }));
    await cliente.modificar('/v1/insumos/1', { nombre: 'Papa' });
    expect(ultima().opciones?.method).toBe('PATCH');
  });

  it('acepta respuestas sin contenido', async () => {
    const { cliente } = preparar(() => new Response(null, { status: 204 }));
    await expect(
      cliente.crear('/v1/cajas/1/liberar', undefined, crypto.randomUUID()),
    ).resolves.toBeUndefined();
  });

  it('entiende problem+json con campos y datos adicionales', async () => {
    const { cliente } = preparar(() =>
      json(
        {
          type: 'urn:cartacloud:error:datos_invalidos',
          title: 'Datos inválidos',
          status: 422,
          codigo: 'datos_invalidos',
          detalle: 'Revisa los campos marcados.',
          campos: { nombre: 'Escribe el nombre.' },
          cola_pendiente: 3,
        },
        422,
        'application/problem+json; charset=utf-8',
      ),
    );
    const error = await falla(cliente.leer('/v1/insumos'));
    expect(error).toMatchObject({
      codigo: 'datos_invalidos',
      estado: 422,
      titulo: 'Datos inválidos',
      detalle: 'Revisa los campos marcados.',
      campos: { nombre: 'Escribe el nombre.' },
      adicionales: { cola_pendiente: 3 },
    });
  });

  it('conserva la referencia de un error interno', async () => {
    const { cliente } = preparar(() =>
      json(
        { title: 'Error', status: 500, codigo: 'error_interno', referencia: '7F3A-91C2' },
        500,
        'application/problem+json',
      ),
    );
    const error = await falla(cliente.leer('/v1/insumos'));
    expect(error.referencia).toBe('7F3A-91C2');
    expect(error.detalle).not.toBe('');
  });

  it.each([
    ['una página HTML de error', () => new Response('<h1>Bad gateway</h1>', { status: 502 })],
    ['un éxito que no es JSON', () => new Response('<html></html>', { status: 200 })],
  ])('no muestra contenido técnico ante %s', async (_caso, respuesta) => {
    const error = await falla(preparar(respuesta).cliente.leer('/v1/insumos'));
    expect(error.codigo).toBe('respuesta_inesperada');
    expect(error.detalle).not.toContain('<');
  });

  it('avisa cuando no hay red', async () => {
    const { cliente } = preparar(() => Promise.reject(new TypeError('Failed to fetch')));
    const error = await falla(cliente.leer('/v1/insumos'));
    expect(error.codigo).toBe('sin_conexion');
    expect(error.estado).toBe(0);
  });

  it('una cancelación no se convierte en error de red', async () => {
    const { cliente } = preparar(() => Promise.reject(new DOMException('', 'AbortError')));
    await expect(cliente.leer('/v1/insumos')).rejects.toMatchObject({ name: 'AbortError' });
  });

  it('avisa una vez al perder la sesión', async () => {
    const { cliente, alPerderSesion } = preparar(() =>
      json({ title: 'x', status: 401, codigo: 'no_autorizado' }, 401, 'application/problem+json'),
    );
    await falla(cliente.leer('/v1/insumos'));
    expect(alPerderSesion).toHaveBeenCalledExactlyOnceWith('abc');
  });

  it.each(['credenciales_invalidas', 'falta_segundo_factor'])(
    'un rechazo al ingresar (%s) no cierra la sesión',
    async (codigo) => {
      const { cliente, alPerderSesion } = preparar(() => json({ codigo, title: 'x' }, 401));
      await falla(cliente.crear('/v1/sesion', {}, crypto.randomUUID()));
      expect(alPerderSesion).not.toHaveBeenCalled();
    },
  );

  it('lee cuánto hay que esperar tras demasiados intentos', async () => {
    const { cliente } = preparar(
      () =>
        new Response(JSON.stringify({ codigo: 'demasiados_intentos', title: 'x' }), {
          status: 429,
          headers: { 'Retry-After': '90' },
        }),
    );
    const error = await falla(cliente.crear('/v1/sesion', {}, crypto.randomUUID()));
    expect(error.espera).toBe(90);
  });

  it('lee una página por cursor', async () => {
    const { cliente, ultima } = preparar(() =>
      json({ datos: [{ id: 1 }], siguiente_cursor: 'xyz' }),
    );
    const pagina = await cliente.listar('/v1/insumos', { q: 'papa' }, { cursor: 'c1', limite: 10 });
    expect(ultima().direccion).toBe('https://api.prueba/v1/insumos?q=papa&cursor=c1&limite=10');
    expect(pagina).toEqual({ datos: [{ id: 1 }], siguienteCursor: 'xyz' });
  });

  it('rechaza una lista con otro formato', async () => {
    const { cliente } = preparar(() => json([{ id: 1 }]));
    const error = await falla(cliente.listar('/v1/insumos', {}, { cursor: null, limite: 10 }));
    expect(error.codigo).toBe('respuesta_inesperada');
  });
});

describe('clave de operación', () => {
  it('es la misma al reintentar los mismos datos', () => {
    const operacion = new ClaveDeOperacion();
    const primera = operacion.para('/v1/insumos', { nombre: 'Papa' });
    expect(primera).toMatch(UUID);
    expect(operacion.para('/v1/insumos', { nombre: 'Papa' })).toBe(primera);
  });

  it('cambia si cambian los datos o la ruta, y después de terminar', () => {
    const operacion = new ClaveDeOperacion();
    const primera = operacion.para('/v1/insumos', { nombre: 'Papa' });
    const segunda = operacion.para('/v1/insumos', { nombre: 'Yuca' });
    expect(segunda).not.toBe(primera);
    expect(operacion.para('/v1/proveedores', { nombre: 'Yuca' })).not.toBe(segunda);
    const tercera = operacion.para('/v1/insumos', { nombre: 'Yuca' });
    operacion.terminar();
    expect(operacion.para('/v1/insumos', { nombre: 'Yuca' })).not.toBe(tercera);
  });
});
