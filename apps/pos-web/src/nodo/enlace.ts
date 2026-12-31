import { enTransaccion, guardarAjuste, leerAjuste, type Escritura } from '../datos/base';
import { ErrorDelPos } from '../datos/error-del-pos';
import type { CierrePendiente, Cuenta, NodoConocido } from '../datos/tipos';
import { anotar, leerEquipo, type Anotacion, type Puesto } from '../operaciones/puesto';
import {
  claveDelEquipo,
  crearCliente,
  FallaDelNodo,
  SinNodo,
  type BuscarEnElNodo,
  type ClienteDelNodo,
} from './cliente';
import type {
  Comanda,
  CuentaDelNodo,
  OperacionEnElNodo,
  PedidoDeImpresion,
  Trabajo,
} from './tipos';
import { cuentaDesdeElNodo, sigueAbierta } from './traductor';

export const PUERTO_DEL_NODO = 9180;
const ESPERA_DE_AVISOS_S = 25;
const MARGEN_MS = 5000;
const ESPERA_DE_SALUD_MS = 4000;
const ESPERA_DE_IMPRESION_MS = 60_000;
const ENTRE_INTENTOS_MS = 5000;

export interface ImpresoraDelNodo {
  id: number;
  nombre: string;
  estado: string;
}
export interface EstadoDelNodo {
  conexion: 'sin_nodo' | 'conectando' | 'conectado' | 'caido';
  problema: string | null;
  impresoras: ImpresoraDelNodo[];
  trabajos: Trabajo[];
  comandas: Comanda[];
}

interface Aviso {
  numero: number;
  tipo: 'cuenta' | 'comanda' | 'comanda_lista' | 'trabajo';
  cuenta?: CuentaDelNodo;
  comanda?: Comanda;
  trabajo?: Trabajo;
}

const PROBLEMAS: Record<string, string> = {
  sin_registrar: 'Falta activar el programa del local con su código del panel.',
  revocado: 'El programa del local fue retirado. Actívalo otra vez.',
  otro_local: 'Ese programa es de otro local. Revisa la dirección.',
};

const conFallo = ({ estado }: Trabajo): boolean => estado === 'error' || estado === 'incierto';

const reemplazar = <T>(
  lista: readonly T[],
  nuevo: T,
  clave: (fila: T) => string,
  queda: boolean,
) =>
  queda && lista.some((fila) => clave(fila) === clave(nuevo))
    ? lista.map((fila) => (clave(fila) === clave(nuevo) ? nuevo : fila))
    : [...lista.filter((fila) => clave(fila) !== clave(nuevo)), ...(queda ? [nuevo] : [])];

async function reflejar(escritura: Escritura, recibida: CuentaDelNodo): Promise<void> {
  const almacen = escritura.objectStore('cuentas');
  const previa = await almacen.get(recibida.ventaId);
  if (previa !== undefined) {
    if (previa.nodo === null || previa.estado !== 'abierta') return;
    if (previa.nodo.version > recibida.version) return;
  }
  if (sigueAbierta(recibida)) await almacen.put(cuentaDesdeElNodo(recibida));
  else if (previa !== undefined) await almacen.delete(previa.id);
}

export const direccionCompleta = (escrita: string): string => {
  const limpia = escrita
    .trim()
    .replace(/^https?:\/\//, '')
    .replace(/\/+$/, '');
  return `http://${limpia.includes(':') ? limpia : `${limpia}:${String(PUERTO_DEL_NODO)}`}`;
};

export class Enlace {
  estado: EstadoDelNodo = {
    conexion: 'sin_nodo',
    problema: null,
    impresoras: [],
    trabajos: [],
    comandas: [],
  };
  readonly #puesto: Puesto;
  readonly #buscar: BuscarEnElNodo;
  readonly #alCambiarCuentas: () => void;
  readonly #oyentes = new Set<() => void>();
  #cliente: ClienteDelNodo | null = null;
  #ultimo = 0;
  #vuelta: AbortController | null = null;
  #cerrando: Promise<void> | null = null;

  constructor(
    puesto: Puesto,
    alCambiarCuentas: () => void = () => undefined,
    buscar: BuscarEnElNodo = (direccion, opciones) => fetch(direccion, opciones),
  ) {
    this.#puesto = puesto;
    this.#alCambiarCuentas = alCambiarCuentas;
    this.#buscar = buscar;
  }

  get configurado(): boolean {
    return this.estado.conexion !== 'sin_nodo';
  }

  get conectado(): boolean {
    return this.estado.conexion === 'conectado';
  }

  escuchar = (oyente: () => void): (() => void) => {
    this.#oyentes.add(oyente);
    return () => this.#oyentes.delete(oyente);
  };

  iniciar = (): (() => void) => {
    const vuelta = new AbortController();
    this.#vuelta?.abort();
    this.#vuelta = vuelta;
    void this.#acompanar(vuelta.signal);
    return () => {
      this.#vuelta?.abort();
    };
  };

  usar = async (escrita: string): Promise<void> => {
    const direccion = direccionCompleta(escrita);
    const salud = await this.#salud(direccion);
    const previo = await leerAjuste(this.#puesto.base, 'nodo');
    await this.#guardar({
      direccion,
      nodoId: previo === undefined ? salud.nodoId : previo.nodoId,
      impresoraId: previo?.impresoraId ?? null,
    });
    this.#cambiar({ conexion: 'conectando' });
    if (this.#vuelta === null || this.#vuelta.signal.aborted) await this.conectar();
    else this.iniciar();
  };

  elegirImpresora = async (impresoraId: number): Promise<void> => {
    const nodo = await leerAjuste(this.#puesto.base, 'nodo');
    if (nodo !== undefined) await this.#guardar({ ...nodo, impresoraId });
  };

  conectar = async (): Promise<boolean> => {
    const nodo = await leerAjuste(this.#puesto.base, 'nodo');
    if (nodo === undefined) return false;
    if (!this.configurado) this.#cambiar({ conexion: 'conectando' });
    try {
      const { nodoId, impresoras } = await this.#salud(nodo.direccion);
      const { token } = await leerEquipo(this.#puesto.base);
      const cliente = crearCliente(nodo.direccion, await claveDelEquipo(token), this.#buscar);
      const [{ ultimoAviso, cuentas }, { comandas }, { trabajos }] = (await Promise.all([
        cliente('/cuentas'),
        cliente('/comandas'),
        cliente('/trabajos'),
      ])) as unknown as [
        { ultimoAviso: number; cuentas: CuentaDelNodo[] },
        { comandas: Comanda[] },
        { trabajos: Trabajo[] },
      ];
      await this.#igualar(cuentas, nodo, nodoId);
      this.#cliente = cliente;
      this.#ultimo = ultimoAviso;
      this.#cambiar({ conexion: 'conectado', problema: null, impresoras, trabajos, comandas });
      this.#alCambiarCuentas();
      await this.cerrarLoCobrado();
      return this.conectado;
    } catch (motivo) {
      this.#caer(motivo);
      return false;
    }
  };

  atender = async (esperaS = ESPERA_DE_AVISOS_S, senal?: AbortSignal): Promise<boolean> => {
    if (this.#cliente === null || !this.conectado) return false;
    try {
      const { ultimo, recargar, avisos } = (await this.#cliente(
        `/avisos?desde=${String(this.#ultimo)}&espera=${String(esperaS)}`,
        { senal, esperaMs: esperaS * 1000 + MARGEN_MS },
      )) as unknown as { ultimo: number; recargar: boolean; avisos: Aviso[] };
      if (recargar) return await this.conectar();
      this.#ultimo = ultimo;
      if (avisos.length > 0) await this.#recibir(avisos);
      return true;
    } catch (motivo) {
      if (senal?.aborted !== true) this.#caer(motivo);
      return false;
    }
  };

  operar = async (
    usuarioId: number,
    ventaId: string,
    { tipo, datos }: OperacionEnElNodo,
    anotacion?: Anotacion,
    operacionUuid: string = crypto.randomUUID(),
  ): Promise<[Cuenta, ...Cuenta[]]> => {
    const respuesta = (await this.#enviar('/cuentas/operaciones', usuarioId, {
      operacion_uuid: operacionUuid,
      tipo,
      venta_id: ventaId,
      ocurrido_en: new Date(this.#puesto.ahora()).toISOString(),
      datos,
    })) as {
      cuenta: CuentaDelNodo;
      nueva?: CuentaDelNodo;
      comandas?: (Comanda & { trabajo: Trabajo | null })[];
    };
    const { cuenta, nueva, comandas = [] } = respuesta;
    await enTransaccion(this.#puesto.base, async (escritura) => {
      await reflejar(escritura, cuenta);
      if (nueva) await reflejar(escritura, nueva);
      if (anotacion) {
        await anotar(escritura, this.#puesto, usuarioId, anotacion.accion, anotacion.detalle);
      }
    });
    for (const { trabajo } of comandas) if (trabajo) this.#anotarTrabajo(trabajo);
    return [cuentaDesdeElNodo(cuenta), ...(nueva ? [cuentaDesdeElNodo(nueva)] : [])];
  };

  imprimir = async (usuarioId: number, pedido: PedidoDeImpresion): Promise<void> => {
    const impresoraId = pedido.impresoraId ?? (await this.#impresoraDeComprobantes());
    await this.#imprimiendo('/imprimir', usuarioId, {
      trabajo_id: crypto.randomUUID(),
      impresora_id: impresoraId,
      tipo: pedido.tipo,
      venta_id: pedido.ventaId ?? null,
      autorizacion_id: pedido.autorizacionId ?? null,
      abrir_cajon: pedido.abrirCajon ?? false,
      ...(pedido.documento === undefined ? {} : { documento: pedido.documento }),
    });
  };

  reintentar = (
    usuarioId: number,
    trabajoId: string,
    como: { impresoraId?: number; noSalio?: boolean; yaSalio?: boolean },
  ): Promise<void> =>
    this.#imprimiendo(`/trabajos/${trabajoId}/reintento`, usuarioId, {
      impresora_id: como.impresoraId ?? null,
      no_salio: como.noSalio ?? false,
      ya_salio: como.yaSalio ?? false,
    });

  avanzarComanda = async (
    usuarioId: number,
    comandaId: string,
    estado: Exclude<Comanda['estado'], 'recibido'>,
  ): Promise<void> => {
    const { comanda } = (await this.#enviar(`/comandas/${comandaId}/estado`, usuarioId, {
      estado,
      ocurrido_en: new Date(this.#puesto.ahora()).toISOString(),
    })) as { comanda: Comanda };
    this.#anotarComanda(comanda);
  };

  cerrarLoCobrado = (): Promise<void> => {
    this.#cerrando ??= this.#cerrarPendientes().finally(() => {
      this.#cerrando = null;
    });
    return this.#cerrando;
  };

  async #acompanar(senal: AbortSignal): Promise<void> {
    const sigue = () => !senal.aborted;
    while (sigue()) {
      let conecta = await this.conectar();
      while (conecta && sigue()) conecta = await this.atender(ESPERA_DE_AVISOS_S, senal);
      if (!sigue()) return;
      await new Promise<void>((listo) => {
        const reloj = setTimeout(listo, ENTRE_INTENTOS_MS);
        senal.addEventListener('abort', () => {
          clearTimeout(reloj);
          listo();
        });
      });
    }
  }

  async #salud(direccion: string) {
    const salud = (await crearCliente(
      direccion,
      '',
      this.#buscar,
    )('/salud', {
      esperaMs: ESPERA_DE_SALUD_MS,
    }).catch(() => {
      throw new ErrorDelPos('nodo_caido');
    })) as unknown as {
      estado: string;
      localId: number | null;
      nodoId: string | null;
      impresoras: ImpresoraDelNodo[];
    };
    const equipo = await leerEquipo(this.#puesto.base);
    const problema =
      salud.estado === 'activo'
        ? salud.localId === equipo.localId
          ? undefined
          : PROBLEMAS['otro_local']
        : (PROBLEMAS[salud.estado] ?? PROBLEMAS['sin_registrar']);
    if (problema !== undefined) throw new FallaDelNodo('nodo_no_sirve', problema, {});
    return salud;
  }

  #guardar(nodo: NodoConocido): Promise<void> {
    return enTransaccion(this.#puesto.base, (escritura) => guardarAjuste(escritura, 'nodo', nodo));
  }

  #cambiar(cambios: Partial<EstadoDelNodo>): void {
    this.estado = { ...this.estado, ...cambios };
    for (const oyente of this.#oyentes) oyente();
  }

  #caer(motivo: unknown): void {
    this.#cambiar({
      conexion: 'caido',
      problema: motivo instanceof FallaDelNodo ? motivo.detalle : null,
    });
  }

  async #igualar(
    cuentas: CuentaDelNodo[],
    nodo: NodoConocido,
    nodoId: string | null,
  ): Promise<void> {
    await enTransaccion(this.#puesto.base, async (escritura) => {
      const almacen = escritura.objectStore('cuentas');
      const esOtro = nodo.nodoId !== nodoId;
      for (const cuenta of await almacen.index('estado').getAll('abierta')) {
        if (cuenta.nodo === null || cuentas.some(({ ventaId }) => ventaId === cuenta.id)) continue;
        if (esOtro) await almacen.put({ ...cuenta, nodo: null });
        else await almacen.delete(cuenta.id);
      }
      for (const cuenta of cuentas) await reflejar(escritura, cuenta);
      if (esOtro) await guardarAjuste(escritura, 'nodo', { ...nodo, nodoId });
    });
  }

  async #recibir(avisos: Aviso[]): Promise<void> {
    const cuentas = avisos.flatMap(({ cuenta }) => cuenta ?? []);
    if (cuentas.length > 0) {
      await enTransaccion(this.#puesto.base, async (escritura) => {
        for (const cuenta of cuentas) await reflejar(escritura, cuenta);
      });
      this.#alCambiarCuentas();
    }
    for (const { comanda, trabajo } of avisos) {
      if (comanda) this.#anotarComanda(comanda);
      if (trabajo) this.#anotarTrabajo(trabajo);
    }
  }

  #anotarComanda(comanda: Comanda): void {
    this.#cambiar({
      comandas: reemplazar(
        this.estado.comandas,
        comanda,
        ({ comandaId }) => comandaId,
        comanda.estado !== 'entregado',
      ),
    });
  }

  #anotarTrabajo(trabajo: Trabajo): void {
    this.#cambiar({
      trabajos: reemplazar(
        this.estado.trabajos,
        trabajo,
        ({ trabajoId }) => trabajoId,
        conFallo(trabajo),
      ),
    });
  }

  async #enviar(
    ruta: string,
    usuarioId: number,
    cuerpo: unknown,
    esperaMs = ESPERA_DE_IMPRESION_MS,
  ): Promise<Record<string, unknown>> {
    if (!this.configurado) throw new ErrorDelPos('sin_nodo');
    if (this.#cliente === null || !this.conectado) throw new ErrorDelPos('nodo_caido');
    const pedido = { usuarioId, cuerpo, esperaMs };
    try {
      return await this.#cliente(ruta, pedido).catch((motivo: unknown) => {
        if (motivo instanceof SinNodo && this.#cliente) return this.#cliente(ruta, pedido);
        throw motivo;
      });
    } catch (motivo) {
      if (motivo instanceof SinNodo) {
        this.#caer(motivo);
        throw new ErrorDelPos('nodo_caido');
      }
      if (motivo instanceof FallaDelNodo) {
        const { cuenta } = motivo.datos as { cuenta?: CuentaDelNodo };
        if (cuenta) {
          await enTransaccion(this.#puesto.base, (escritura) => reflejar(escritura, cuenta));
        }
      }
      throw motivo;
    }
  }

  async #imprimiendo(ruta: string, usuarioId: number, cuerpo: unknown): Promise<void> {
    try {
      const { trabajo } = (await this.#enviar(ruta, usuarioId, cuerpo)) as { trabajo: Trabajo };
      this.#anotarTrabajo(trabajo);
    } catch (motivo) {
      if (motivo instanceof FallaDelNodo) {
        const { trabajo } = motivo.datos as { trabajo?: Trabajo };
        if (trabajo) this.#anotarTrabajo(trabajo);
      }
      throw motivo;
    }
  }

  async #impresoraDeComprobantes(): Promise<number> {
    const nodo = await leerAjuste(this.#puesto.base, 'nodo');
    const impresoras = (
      await this.#puesto.base.getAllFromIndex('maestros', 'entidad', 'impresora')
    ).map(({ datos }) => datos as { id: number; uso: string });
    const sirven = impresoras.filter(({ uso }) => uso !== 'comanda');
    const elegida = sirven.find(({ id }) => id === nodo?.impresoraId) ?? sirven[0];
    if (elegida === undefined) throw new ErrorDelPos('sin_impresora');
    return elegida.id;
  }

  async #cerrarPendientes(): Promise<void> {
    for (;;) {
      const [primero] = (await leerAjuste(this.#puesto.base, 'cierresEnElNodo')) ?? [];
      if (primero === undefined || !this.conectado) return;
      try {
        await this.#cerrar(primero);
      } catch (motivo) {
        if (motivo instanceof FallaDelNodo) this.#cambiar({ problema: motivo.detalle });
        return;
      }
      await enTransaccion(this.#puesto.base, async (escritura) => {
        const quedan = (await leerAjuste(escritura, 'cierresEnElNodo')) ?? [];
        await guardarAjuste(
          escritura,
          'cierresEnElNodo',
          quedan.filter(({ operacionUuid }) => operacionUuid !== primero.operacionUuid),
        );
      });
    }
  }

  async #cerrar({ operacionUuid, cuentaId, usuarioId, cobradaEn }: CierrePendiente): Promise<void> {
    const cerrar = () =>
      this.operar(
        usuarioId,
        cuentaId,
        { tipo: 'cerrar_por_cobro', datos: { cobrada_en: cobradaEn } },
        undefined,
        operacionUuid,
      );
    try {
      await cerrar();
    } catch (motivo) {
      if (!(motivo instanceof FallaDelNodo)) throw motivo;
      if (motivo.codigo === 'cuenta_cerrada' || motivo.codigo === 'no_encontrado') return;
      const { cuenta } = motivo.datos as { cuenta?: CuentaDelNodo };
      if (!cuenta || !['cuenta_cambio', 'cuenta_en_cobro'].includes(motivo.codigo)) throw motivo;
      await this.#avisarDiferencias(cuenta, usuarioId);
      await this.operar(usuarioId, cuentaId, {
        tipo: 'tomar_para_cobro',
        datos: { version: cuenta.version, forzar: true },
      });
      await cerrar();
    }
  }

  async #avisarDiferencias(recibida: CuentaDelNodo, usuarioId: number): Promise<void> {
    await enTransaccion(this.#puesto.base, async (escritura) => {
      const cobrada = await escritura.objectStore('cuentas').get(recibida.ventaId);
      const cobradoMil = new Map<string, number>();
      for (const { id, parteDe, cantidadMil } of cobrada?.lineas ?? []) {
        const clave = parteDe ?? id;
        cobradoMil.set(clave, (cobradoMil.get(clave) ?? 0) + cantidadMil);
      }
      const faltan = recibida.lineas.flatMap((linea) => {
        const sobraMil =
          linea.cantidadMil - linea.cantidadAnuladaMil - (cobradoMil.get(linea.id) ?? 0);
        return sobraMil > 0 ? [`${String(sobraMil / 1000)} ${linea.nombre}`] : [];
      });
      if (faltan.length === 0) return;
      const mesa =
        recibida.mesaId === null
          ? undefined
          : await escritura.objectStore('maestros').get(['mesa', String(recibida.mesaId)]);
      const donde = mesa
        ? `la mesa ${String((mesa.datos as { numero: number }).numero)}`
        : `el pedido ${String(recibida.numeroPedido)}`;
      const ahora = new Date(this.#puesto.ahora()).toISOString();
      await escritura.objectStore('rechazos').put({
        secuencia: 0,
        operacionUuid: recibida.ventaId,
        tipo: 'venta.registrar',
        horaDispositivo: ahora,
        usuarioId,
        dependeDe: [],
        datos: {},
        motivo: 'cobrada_incompleta',
        detalle: `En ${donde} se agregó después del cobro: ${faltan.join(', ')}. Cóbralo aparte.`,
        rechazadaEn: ahora,
      });
    });
  }
}
