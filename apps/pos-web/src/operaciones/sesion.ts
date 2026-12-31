import { enTransaccion } from '../datos/base';
import { ErrorDelPos } from '../datos/error-del-pos';
import type { Autorizacion, Usuario } from '../datos/tipos';
import { anotar, horaDe, leerUno, type Puesto } from './puesto';

const aBytes = (texto: string) => Uint8Array.from(atob(texto), (letra) => letra.charCodeAt(0));

async function coincide(usuario: Usuario, pin: string | null): Promise<boolean> {
  const { pinHash, pinSal, pinIteraciones } = usuario;
  if (pin === null || pinHash === null || pinSal === null || pinIteraciones === null) return false;
  const clave = await crypto.subtle.importKey(
    'raw',
    new TextEncoder().encode(pin),
    'PBKDF2',
    false,
    ['deriveBits'],
  );
  const esperado = aBytes(pinHash);
  const bits = await crypto.subtle.deriveBits(
    { name: 'PBKDF2', hash: 'SHA-256', salt: aBytes(pinSal), iterations: pinIteraciones },
    clave,
    esperado.length * 8,
  );
  const obtenido = new Uint8Array(bits);
  return esperado.reduce((distinto, byte, i) => distinto | (byte ^ (obtenido[i] ?? 0)), 0) === 0;
}

export async function comprobar(
  puesto: Puesto,
  usuarioId: number,
  pin: string | null,
  exigePin: (usuario: Usuario) => boolean,
): Promise<Usuario> {
  const fila = await puesto.base.get('maestros', ['usuario', String(usuarioId)]);
  if (fila === undefined) throw new ErrorDelPos('usuario_desconocido');
  const usuario = fila.datos as Usuario;
  if (!exigePin(usuario)) return usuario;
  const correcto = await coincide(usuario, pin);

  const problema = await enTransaccion(puesto.base, async (escritura) => {
    const { fallosDePinPermitidos, bloqueoDePinMs } = puesto.parametros;
    const almacen = escritura.objectStore('intentos');
    const previo = await almacen.get(usuarioId);
    const ahora = puesto.ahora();
    const enEspera = previo !== undefined && previo.bloqueadoHasta > ahora;
    if (enEspera && previo.bloqueadoHasta - ahora <= bloqueoDePinMs) {
      return new ErrorDelPos('demasiados_intentos', {
        minutos: Math.ceil((previo.bloqueadoHasta - ahora) / 60_000),
      });
    }
    if (correcto) {
      await almacen.delete(usuarioId);
      return null;
    }
    const fallos = (previo?.bloqueadoHasta ? 0 : (previo?.fallos ?? 0)) + 1;
    const bloqueado = fallos >= fallosDePinPermitidos;
    await almacen.put({
      usuarioId,
      fallos,
      bloqueadoHasta: bloqueado ? ahora + bloqueoDePinMs : 0,
    });
    if (bloqueado) await anotar(escritura, puesto, usuarioId, 'pos.fallar_pin', { fallos });
    return new ErrorDelPos('pin_incorrecto');
  });
  if (problema) throw problema;
  return usuario;
}

export async function entrar(
  puesto: Puesto,
  usuarioId: number,
  pin: string | null,
): Promise<Usuario> {
  const usuario = await comprobar(puesto, usuarioId, pin, ({ pidePin }) => pidePin);
  await enTransaccion(puesto.base, (escritura) =>
    anotar(escritura, puesto, usuarioId, 'pos.entrar', {}),
  );
  return usuario;
}

export async function autorizar(
  puesto: Puesto,
  pedido: {
    usuarioId: number;
    pin: string;
    capacidad: string;
    solicitadoPor: number;
    objetoTipo: string;
    objetoId: string;
  },
): Promise<Autorizacion> {
  const { usuarioId, pin, capacidad, solicitadoPor, objetoTipo, objetoId } = pedido;
  const usuario = await comprobar(puesto, usuarioId, pin, () => true);
  if (!usuario.capacidades.includes(capacidad)) throw new ErrorDelPos('sin_permiso');
  if (usuarioId === solicitadoPor && !usuario.autorizaLoPropio.includes(capacidad)) {
    throw new ErrorDelPos('autorizacion_propia');
  }
  return {
    id: crypto.randomUUID(),
    capacidad,
    solicitadoPor,
    autorizadoPor: usuarioId,
    objetoTipo,
    objetoId,
    ocurridoEn: horaDe(puesto),
  };
}

export const buscarUsuario = (puesto: Puesto, usuarioId: number): Promise<Usuario | undefined> =>
  enTransaccion(puesto.base, (escritura) => leerUno(escritura, 'usuario', usuarioId));
