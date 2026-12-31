import { enTransaccion, guardarAjuste, leerAjuste, type Escritura } from '../datos/base';
import type { Operacion, Serie, UltimaMarca } from '../datos/tipos';
import { anotarAgotado, type CambioDeAgotado } from '../operaciones/agotados';
import { anotarUltimaMarca } from '../operaciones/marcacion';
import type { Puesto } from '../operaciones/puesto';
import { FallaDelServidor, type Servidor } from './api';
import type { Descarga, ResultadoDeOperacion, TurnoRecibido } from './traductor';

const OPERACIONES_POR_LOTE = 200;
const ENTRE_CICLOS_MS = 30_000;
const PRIMERA_ESPERA_MS = 2000;
const ESPERA_MAXIMA_MS = 300_000;

export type ProblemaDeSincronizacion = 'revocado' | 'sin_acceso' | 'falla' | 'detenida';

export interface EstadoDeSincronizacion {
  enLinea: boolean;
  trabajando: boolean;
  problema: ProblemaDeSincronizacion | null;
}

export const esperaTras = (fallos: number): number =>
  Math.min(PRIMERA_ESPERA_MS * 2 ** (Math.min(fallos, 20) - 1), ESPERA_MAXIMA_MS);

export class MotorDeSincronizacion {
  estado: EstadoDeSincronizacion = { enLinea: false, trabajando: false, problema: null };
  readonly #puesto: Puesto;
  readonly #servidor: Servidor;
  readonly #oyentes = new Set<() => void>();
  #enCurso: Promise<void> | null = null;
  #fallos = 0;
  #hayCambios = false;
  #reloj: ReturnType<typeof setTimeout> | undefined;
  #activo = false;

  constructor(puesto: Puesto, servidor: Servidor) {
    this.#puesto = puesto;
    this.#servidor = servidor;
  }

  escuchar = (oyente: () => void): (() => void) => {
    this.#oyentes.add(oyente);
    return () => this.#oyentes.delete(oyente);
  };

  iniciar = (): (() => void) => {
    const alConectar = () => {
      this.#fallos = 0;
      this.#programar(0);
    };
    const alDesconectar = () => {
      this.#cambiar({ enLinea: false });
    };
    this.#activo = true;
    window.addEventListener('online', alConectar);
    window.addEventListener('offline', alDesconectar);
    this.#programar(0);
    return () => {
      this.#activo = false;
      clearTimeout(this.#reloj);
      window.removeEventListener('online', alConectar);
      window.removeEventListener('offline', alDesconectar);
    };
  };

  avisarCambio = (): void => {
    this.#hayCambios = true;
    if (this.#fallos === 0) this.#programar(0);
  };

  sincronizar = (): Promise<void> => {
    this.#enCurso ??= this.#hastaTerminar().finally(() => {
      this.#enCurso = null;
    });
    return this.#enCurso;
  };

  async #hastaTerminar(): Promise<void> {
    do {
      this.#hayCambios = false;
      await this.#ciclo();
    } while (this.#huboCambios() && this.#fallos === 0);
  }

  #huboCambios(): boolean {
    return this.#hayCambios;
  }

  #programar(espera: number): void {
    if (!this.#activo) return;
    clearTimeout(this.#reloj);
    this.#reloj = setTimeout(() => {
      void this.sincronizar().then(() => {
        this.#programar(this.#fallos === 0 ? ENTRE_CICLOS_MS : esperaTras(this.#fallos));
      });
    }, espera);
  }

  #cambiar(cambios: Partial<EstadoDeSincronizacion>): void {
    this.estado = { ...this.estado, ...cambios };
    for (const oyente of this.#oyentes) oyente();
  }

  async #ciclo(): Promise<void> {
    const equipo = await leerAjuste(this.#puesto.base, 'equipo');
    if (equipo === undefined) return;
    this.#cambiar({ trabajando: true });
    try {
      const problema = await this.#subir(equipo.token);
      if (problema !== 'revocado') await this.#descargar(equipo.token);
      this.#fallos = problema === null ? 0 : this.#fallos + 1;
      this.#cambiar({ enLinea: true, trabajando: false, problema });
    } catch (motivo) {
      this.#fallos++;
      const tipo = motivo instanceof FallaDelServidor ? motivo.tipo : 'falla';
      if (tipo === 'revocado') await this.#marcarRevocado();
      this.#cambiar({
        enLinea: tipo === 'revocado' || tipo === 'sin_acceso',
        trabajando: false,
        problema: tipo === 'sin_red' ? null : tipo,
      });
    }
  }

  async #subir(token: string): Promise<ProblemaDeSincronizacion | null> {
    let revocado = (await leerAjuste(this.#puesto.base, 'revocado')) ?? false;
    for (;;) {
      const lote = await this.#puesto.base.getAll('cola', undefined, OPERACIONES_POR_LOTE);
      if (lote.length === 0) return revocado ? 'revocado' : null;
      const antes = this.#puesto.ahora();
      const respuesta = await this.#servidor.subir(
        token,
        lote,
        new Date(antes).toISOString(),
        await this.#puesto.base.count('cola'),
      );
      const porUuid = new Map(respuesta.resultados.map((fila) => [fila.operacionUuid, fila]));
      const resueltas = await enTransaccion(this.#puesto.base, async (escritura) => {
        await this.#anotarHora(escritura, antes, respuesta.horaServidor);
        let cuenta = 0;
        for (const operacion of lote) {
          const resultado = porUuid.get(operacion.operacionUuid);
          if (resultado && resultado.resultado !== 'pendiente') {
            await this.#resolver(escritura, operacion, resultado);
            cuenta++;
          }
        }
        return cuenta;
      });
      if (respuesta.revocado && !revocado) {
        await this.#marcarRevocado();
        revocado = true;
      }
      if (resueltas < lote.length) return 'detenida';
    }
  }

  async #resolver(
    escritura: Escritura,
    operacion: Operacion,
    { resultado, motivo, detalle }: ResultadoDeOperacion,
  ): Promise<void> {
    await escritura.objectStore('cola').delete(operacion.secuencia);
    if (resultado === 'rechazada') {
      await escritura.objectStore('rechazos').put({
        ...operacion,
        motivo,
        detalle,
        rechazadaEn: new Date(this.#puesto.ahora()).toISOString(),
      });
    } else if (operacion.tipo === 'turno.cerrar') {
      const turno = await escritura.objectStore('turnos').get(operacion.datos['turnoId'] as string);
      if (turno) await escritura.objectStore('turnos').put({ ...turno, estado: 'cerrado' });
    }
  }

  async #descargar(token: string): Promise<void> {
    const antes = this.#puesto.ahora();
    const descarga = await this.#servidor.descargar(
      token,
      await leerAjuste(this.#puesto.base, 'marca'),
    );
    await enTransaccion(this.#puesto.base, async (escritura) => {
      await this.#anotarHora(escritura, antes, descarga.horaServidor);
      await reemplazarMaestros(escritura, descarga);
      await conservarLoPendiente(escritura);
      if (descarga.series) await actualizarSeries(escritura, descarga.series);
      if (descarga.turno) await continuarTurno(escritura, descarga.turno);
      await guardarAjuste(escritura, 'marca', descarga.marca);
    });
  }

  async #anotarHora(escritura: Escritura, antes: number, horaServidor: number): Promise<void> {
    const ahora = this.#puesto.ahora();
    await guardarAjuste(escritura, 'reloj', {
      desfaseMs: Math.round((antes + ahora) / 2) - horaServidor,
      horaVista: ahora,
    });
  }

  #marcarRevocado(): Promise<void> {
    return enTransaccion(this.#puesto.base, (escritura) =>
      guardarAjuste(escritura, 'revocado', true),
    );
  }
}

async function reemplazarMaestros(escritura: Escritura, { maestros }: Descarga): Promise<void> {
  const almacen = escritura.objectStore('maestros');
  for (const [entidad, filas] of maestros) {
    for (const clave of await almacen.index('entidad').getAllKeys(entidad)) {
      await almacen.delete(clave);
    }
    for (const fila of filas) await almacen.put(fila);
  }
}

async function conservarLoPendiente(escritura: Escritura): Promise<void> {
  for (const { tipo, usuarioId, datos } of await escritura.objectStore('cola').getAll()) {
    if (tipo === 'agotado.cambiar') {
      await anotarAgotado(escritura, datos as unknown as CambioDeAgotado);
    } else if (tipo === 'marcacion.registrar') {
      const { tipo: marca, ocurridoEn } = datos as unknown as UltimaMarca;
      await anotarUltimaMarca(escritura, { id: usuarioId, tipo: marca, ocurridoEn });
    }
  }
}

async function actualizarSeries(escritura: Escritura, recibidas: readonly Serie[]): Promise<void> {
  const almacen = escritura.objectStore('series');
  const igual = (una: Serie, otra: Serie) => una.tipo === otra.tipo && una.serie === otra.serie;
  const locales = await almacen.getAll();
  for (const local of locales) {
    if (!recibidas.some((recibida) => igual(recibida, local))) {
      await almacen.put({ ...local, estado: 'congelada' });
    }
  }
  for (const recibida of recibidas) {
    const local = locales.find((candidata) => igual(candidata, recibida));
    await almacen.put({
      ...recibida,
      ultimoCorrelativo: Math.max(recibida.ultimoCorrelativo, local?.ultimoCorrelativo ?? 0),
      ultimaEmision: local?.ultimaEmision ?? null,
    });
  }
}

async function continuarTurno(escritura: Escritura, recibido: TurnoRecibido): Promise<void> {
  const almacen = escritura.objectStore('turnos');
  const abiertos = await almacen.index('estado').count('abierto');
  if (abiertos > 0 || (await almacen.get(recibido.id)) !== undefined) return;
  await almacen.add({
    ...recibido,
    operacionUuid: null,
    continuado: true,
    estado: 'abierto',
    cerradoPor: null,
    cerradoEn: null,
    declaraciones: [],
  });
}
