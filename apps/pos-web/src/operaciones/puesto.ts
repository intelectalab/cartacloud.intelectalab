import { guardarAjuste, leerAjuste, type Base, type Escritura } from '../datos/base';
import { ErrorDelPos } from '../datos/error-del-pos';
import type {
  Autorizacion,
  Cuenta,
  Entidad,
  Equipo,
  Maestros,
  Operacion,
  TipoDeOperacion,
  Turno,
  Usuario,
} from '../datos/tipos';
import { estadoDelReloj } from '../dominio/reloj';
import type { OperacionEnElNodo, PedidoDeImpresion } from '../nodo/tipos';
import type { Parametros } from '../parametros';

export interface Anotacion {
  accion: string;
  detalle: Record<string, unknown>;
}
export interface NodoCompartido {
  readonly configurado: boolean;
  readonly conectado: boolean;
  operar: (
    usuarioId: number,
    ventaId: string,
    operacion: OperacionEnElNodo,
    anotacion?: Anotacion,
  ) => Promise<[Cuenta, ...Cuenta[]]>;
  cerrarLoCobrado: () => Promise<void>;
  imprimir: (usuarioId: number, pedido: PedidoDeImpresion) => Promise<void>;
}

export interface Puesto {
  nodo?: NodoCompartido;
  base: Base;
  ahora: () => number;
  parametros: Parametros;
}

export const horaDe = (puesto: Puesto): string => new Date(puesto.ahora()).toISOString();

export async function leerTodos<E extends Entidad>(
  escritura: Escritura,
  entidad: E,
): Promise<Maestros[E][]> {
  const filas = await escritura.objectStore('maestros').index('entidad').getAll(entidad);
  return filas.map(({ datos }) => datos as Maestros[E]);
}

export async function leerUno<E extends Entidad>(
  escritura: Escritura,
  entidad: E,
  id: number,
): Promise<Maestros[E] | undefined> {
  const fila = await escritura.objectStore('maestros').get([entidad, String(id)]);
  return fila?.datos as Maestros[E] | undefined;
}

export async function leerEquipo(escritura: Parameters<typeof leerAjuste>[0]): Promise<Equipo> {
  const equipo = await leerAjuste(escritura, 'equipo');
  if (equipo === undefined) throw new ErrorDelPos('sin_equipo');
  return equipo;
}

export async function leerLugar(
  escritura: Escritura,
): Promise<{ empresa: Maestros['empresa']; local: Maestros['local'] }> {
  const { localId } = await leerEquipo(escritura);
  const [empresa] = await leerTodos(escritura, 'empresa');
  const local = await leerUno(escritura, 'local', localId);
  if (empresa === undefined || local === undefined) throw new ErrorDelPos('sin_equipo');
  return { empresa, local };
}

export async function exigirPermiso(
  escritura: Escritura,
  usuarioId: number,
  capacidad: string,
): Promise<Usuario> {
  const usuario = await leerUno(escritura, 'usuario', usuarioId);
  if (usuario === undefined) throw new ErrorDelPos('usuario_desconocido');
  if (!usuario.capacidades.includes(capacidad)) throw new ErrorDelPos('sin_permiso');
  return usuario;
}

export async function turnoAbierto(escritura: Escritura): Promise<Turno> {
  const turno = await escritura.objectStore('turnos').index('estado').get('abierto');
  if (turno === undefined) throw new ErrorDelPos('sin_turno');
  return turno;
}

export const aperturaDe = ({ operacionUuid }: Turno): string[] =>
  operacionUuid === null ? [] : [operacionUuid];

export async function revisarReloj(escritura: Escritura, puesto: Puesto): Promise<void> {
  const reloj = (await leerAjuste(escritura, 'reloj')) ?? { desfaseMs: 0, horaVista: 0 };
  if (estadoDelReloj(reloj, puesto.ahora(), puesto.parametros) === 'bloquea') {
    throw new ErrorDelPos('reloj_desfasado');
  }
}

export async function encolar(
  escritura: Escritura,
  puesto: Puesto,
  operacion: {
    tipo: TipoDeOperacion;
    usuarioId: number;
    datos: Record<string, unknown>;
    dependeDe?: string[];
    operacionUuid?: string;
  },
): Promise<string> {
  const secuencia = ((await leerAjuste(escritura, 'secuencia')) ?? 0) + 1;
  const reloj = await leerAjuste(escritura, 'reloj');
  const operacionUuid = operacion.operacionUuid ?? crypto.randomUUID();
  const completa: Operacion = {
    secuencia,
    operacionUuid,
    tipo: operacion.tipo,
    usuarioId: operacion.usuarioId,
    datos: operacion.datos,
    dependeDe: operacion.dependeDe ?? [],
    horaDispositivo: horaDe(puesto),
  };
  await guardarAjuste(escritura, 'secuencia', secuencia);
  await guardarAjuste(escritura, 'reloj', {
    desfaseMs: reloj?.desfaseMs ?? 0,
    horaVista: Math.max(reloj?.horaVista ?? 0, puesto.ahora()),
  });
  await escritura.objectStore('cola').add(completa);
  return operacionUuid;
}

export const anotar = (
  escritura: Escritura,
  puesto: Puesto,
  usuarioId: number,
  accion: string,
  detalle: Record<string, unknown>,
): Promise<string> =>
  encolar(escritura, puesto, {
    tipo: 'bitacora.local',
    usuarioId,
    datos: { accion, detalle, ocurridoEn: horaDe(puesto) },
  });

export async function usarAutorizacion(
  escritura: Escritura,
  puesto: Puesto,
  autorizacion: Autorizacion,
  { capacidad, objetoId }: { capacidad: string; objetoId: string },
): Promise<string | null> {
  if (autorizacion.capacidad !== capacidad || autorizacion.objetoId !== objetoId) {
    throw new ErrorDelPos('autorizacion_invalida');
  }
  return registrarAutorizacion(escritura, puesto, autorizacion);
}

export async function registrarAutorizacion(
  escritura: Escritura,
  puesto: Puesto,
  autorizacion: Autorizacion,
): Promise<string | null> {
  const almacen = escritura.objectStore('autorizaciones');
  if ((await almacen.get(autorizacion.id)) !== undefined) return null;
  await almacen.add(autorizacion);
  const { id, ...datos } = autorizacion;
  return encolar(escritura, puesto, {
    tipo: 'autorizacion.registrar',
    usuarioId: autorizacion.solicitadoPor,
    datos: { autorizacionId: id, ...datos },
  });
}
