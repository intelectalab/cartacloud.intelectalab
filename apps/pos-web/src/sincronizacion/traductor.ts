import type {
  Entidad,
  Equipo,
  LineaDeComprobante,
  Maestro,
  ModoDeEquipo,
  Operacion,
  Serie,
  Turno,
} from '../datos/tipos';

type Objeto = Record<string, unknown>;

export type TurnoRecibido = Pick<
  Turno,
  'id' | 'diaOperativo' | 'abiertoPor' | 'abiertoEn' | 'fondoCent'
>;

export interface Descarga {
  marca: string;
  horaServidor: number;
  maestros: Map<Entidad, Maestro[]>;
  series: Serie[] | null;
  turno: TurnoRecibido | null;
}

export type Resultado = 'aceptada' | 'repetida' | 'rechazada' | 'pendiente';
export interface ResultadoDeOperacion {
  operacionUuid: string;
  resultado: Resultado;
  motivo: string;
  detalle: string;
}
export interface RespuestaDeCarga {
  horaServidor: number;
  revocado: boolean;
  resultados: ResultadoDeOperacion[];
}

const ENTIDADES: Record<Entidad, true> = {
  empresa: true,
  local: true,
  caja: true,
  ambiente: true,
  mesa: true,
  categoria: true,
  producto: true,
  modificador_grupo: true,
  modificador: true,
  producto_modificador_grupo: true,
  combo_componente: true,
  combo_sustituto: true,
  area_preparacion: true,
  impresora: true,
  personalizacion: true,
  ultima_marca: true,
  pedido_del_dia: true,
  nodo_local: true,
  promocion: true,
  cupon: true,
  lista_precio: true,
  precio: true,
  agotado: true,
  tasa_impuesto: true,
  empresa_regimen: true,
  usuario: true,
};
const esEntidad = (nombre: string): nombre is Entidad => nombre in ENTIDADES;

const esObjeto = (valor: unknown): valor is Objeto =>
  typeof valor === 'object' && valor !== null && !Array.isArray(valor);

function renombrar(valor: unknown, nombre: (clave: string) => string): unknown {
  if (Array.isArray(valor)) return valor.map((parte: unknown) => renombrar(parte, nombre));
  if (!esObjeto(valor)) return valor;
  return Object.fromEntries(
    Object.entries(valor).map(([clave, dato]) => [nombre(clave), renombrar(dato, nombre)]),
  );
}

export const deServidor = (valor: unknown): unknown =>
  renombrar(valor, (clave) =>
    clave.replace(/_([a-z0-9])/g, (_, letra: string) => letra.toUpperCase()),
  );

const aServidor = (valor: unknown): unknown =>
  renombrar(valor, (clave) => clave.replace(/[A-Z]/g, (letra) => `_${letra.toLowerCase()}`));

function datosDe({ tipo, datos }: Operacion): Objeto {
  if (tipo !== 'comprobante.emitir') return datos;
  const { lineas, bolsas, ...resto } = datos as Objeto & {
    lineas: LineaDeComprobante[];
    bolsas: number;
  };
  return {
    ...resto,
    detalle: lineas.map(({ totalCent: _total, descuentoCent: _descuento, ...linea }, i) => ({
      ...linea,
      icbperBolsas: i === 0 && bolsas > 0 ? bolsas : null,
    })),
  };
}

export const operacionParaEnviar = (operacion: Operacion): unknown =>
  aServidor({
    operacionUuid: operacion.operacionUuid,
    tipo: operacion.tipo,
    secuenciaLocal: operacion.secuencia,
    horaDispositivo: operacion.horaDispositivo,
    usuarioId: operacion.usuarioId,
    dependeDe: operacion.dependeDe,
    datos: datosDe(operacion),
  });

const claveDe = (fila: Objeto, posicion: number): string =>
  typeof fila['id'] === 'number' ? String(fila['id']) : `fila-${String(posicion)}`;

export function leerDescarga(contenido: unknown): Descarga {
  const { marca, horaServidor } = deServidor(contenido) as { marca: string; horaServidor: string };
  const maestros = new Map<Entidad, Maestro[]>();
  let series: Serie[] | null = null;
  let turno: TurnoRecibido | null = null;
  const { entidades } = contenido as { entidades: Record<string, unknown[]> };
  for (const [entidad, filas] of Object.entries(entidades)) {
    const traducidas = filas.map(deServidor) as Objeto[];
    if (esEntidad(entidad)) {
      maestros.set(
        entidad,
        traducidas.map(
          (datos, i) => ({ entidad, clave: claveDe(datos, i), datos }) as unknown as Maestro,
        ),
      );
    } else if (entidad === 'serie_comprobante') {
      series = traducidas.map((fila) => ({
        tipo: fila['tipo'] as string,
        serie: fila['serie'] as string,
        ultimoCorrelativo: fila['ultimoCorrelativoRecibido'] as number,
        estado: fila['estado'] as Serie['estado'],
        ultimaEmision: null,
        modificaTipo: (fila['modificaTipo'] ?? null) as string | null,
      }));
    } else if (entidad === 'turno_caja') {
      turno = (traducidas[0] as TurnoRecibido | undefined) ?? null;
    }
  }
  return { marca, horaServidor: Date.parse(horaServidor), maestros, series, turno };
}

export function leerCarga(contenido: unknown): RespuestaDeCarga {
  const { horaServidor, equipo, resultados } = deServidor(contenido) as {
    horaServidor: string;
    equipo: string;
    resultados: {
      operacionUuid: string;
      resultado: Resultado;
      motivo?: string;
      detalle?: string;
    }[];
  };
  return {
    horaServidor: Date.parse(horaServidor),
    revocado: equipo === 'revocado',
    resultados: resultados.map((resultado) => ({ motivo: '', detalle: '', ...resultado })),
  };
}

export function leerRegistro(
  contenido: unknown,
  nombre: string,
): { equipo: Equipo; horaServidor: number } {
  const datos = deServidor(contenido) as {
    dispositivoId: string;
    token: string;
    modo: ModoDeEquipo;
    localId: number;
    cajaId: number | null;
    horaServidor: string;
  };
  const { horaServidor, ...equipo } = datos;
  return { equipo: { ...equipo, nombre }, horaServidor: Date.parse(horaServidor) };
}
