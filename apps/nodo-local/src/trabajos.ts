import { huellaDe, type Almacen } from './almacen.ts';
import { bytesDe, exigirFirma, leerComprobante, leerPrecuenta } from './documentos.ts';
import { detalleDeImpresion, ErrorDelNodo, invalido, type Codigo } from './errores.ts';
import {
  enviarA,
  estadoDe,
  FalloDeImpresion,
  type EstadoDeImpresora,
  type Esperas,
} from './salidas/salida.ts';
import type { Comanda, Impresora, Objeto, TipoDeTrabajo, Trabajo, Usuario } from './tipos.ts';
import { Lector } from './validar.ts';

const TITULOS: Record<TipoDeTrabajo, string> = {
  comanda: 'Comanda',
  precuenta: 'Precuenta',
  comprobante: 'Comprobante',
  prueba: 'Prueba',
  abrir_cajon: 'Abrir cajón',
};
const ESTADO_DEL_FALLO: Partial<Record<Codigo, EstadoDeImpresora>> = {
  impresora_sin_papel: 'sin_papel',
  impresora_abierta: 'abierta',
  impresora_sin_respuesta: 'sin_respuesta',
};

const exigir = (usuario: Usuario, capacidad: string): void => {
  if (!usuario.capacidades.includes(capacidad)) throw new ErrorDelNodo('sin_capacidad');
};

export class Trabajos {
  estados = new Map<number, EstadoDeImpresora>();
  #almacen: Almacen;
  #esperas: Esperas;
  #enCurso = new Map<string, Promise<Trabajo>>();
  #filas = new Map<number, Promise<unknown>>();
  #detenido = false;

  constructor(almacen: Almacen, esperas: Esperas) {
    this.#almacen = almacen;
    this.#esperas = esperas;
  }

  recuperar(): void {
    this.#almacen.enTransaccion(() => {
      for (const trabajo of this.#almacen.trabajosPor('en_cola', 'imprimiendo')) {
        this.#fallar(
          trabajo,
          trabajo.estado === 'imprimiendo' ? 'impresion_incierta' : 'nodo_reiniciado',
        );
      }
    });
  }

  detener(): void {
    this.#detenido = true;
  }

  #apagado(): boolean {
    return this.#detenido;
  }

  impresora(id: number): Impresora {
    const impresora = this.#almacen.configuracion().impresoras.find((una) => una.id === id);
    if (!impresora)
      throw new ErrorDelNodo(
        'no_encontrado',
        {},
        'Esa impresora ya no está en el local. Elige otra.',
      );
    return impresora;
  }

  crear(
    trabajoId: string,
    tipo: TipoDeTrabajo,
    impresora: Impresora,
    contenido: Objeto,
    huella: string,
    origen: { titulo: string; comanda_id?: string; venta_id?: string | null },
  ): Trabajo {
    const trabajo: Trabajo = {
      trabajo_id: trabajoId,
      tipo,
      titulo: origen.titulo,
      impresora_id: impresora.id,
      impresora: impresora.nombre,
      estado: 'en_cola',
      codigo: null,
      detalle: null,
      intentos: 0,
      impreso_en: null,
      comanda_id: origen.comanda_id ?? null,
      venta_id: origen.venta_id ?? null,
    };
    this.#almacen.crearTrabajo(trabajo, huella, contenido);
    return trabajo;
  }

  async recibir(cuerpo: unknown, usuario: Usuario): Promise<Trabajo> {
    const lector = new Lector(cuerpo);
    const trabajoId = lector.uuid('trabajo_id');
    const impresora = this.impresora(lector.entero('impresora_id', 1));
    const tipo = lector.uno('tipo', ['precuenta', 'comprobante', 'prueba', 'abrir_cajon']);
    const ventaId = lector.opcional('venta_id', (campo) => lector.uuid(campo));
    const autorizacionId = lector.opcional('autorizacion_id', (campo) => lector.uuid(campo));
    const contenido: Objeto = { abrir_cajon: tipo === 'comprobante' && lector.si('abrir_cajon') };
    let titulo = TITULOS[tipo];
    if (tipo === 'precuenta') {
      exigir(usuario, 'precuenta.imprimir');
      const documento = leerPrecuenta(lector.dentro('documento'));
      contenido['documento'] = documento;
      titulo = `${titulo}, ${documento.cuenta}`;
    } else if (tipo === 'comprobante') {
      exigir(usuario, 'venta.cobrar');
      const documento = leerComprobante(lector.dentro('documento'));
      contenido['documento'] = documento;
      titulo = `${titulo} ${documento.serie}-${String(documento.correlativo)}`;
      exigirFirma(documento, this.#almacen.configuracion());
    } else if (tipo === 'abrir_cajon') {
      if (autorizacionId === null)
        exigir(usuario, ventaId === null ? 'cajon.abrir_sin_venta' : 'venta.cobrar');
      if (!impresora.abre_cajon) throw invalido('impresora_id');
    }
    const huella = huellaDe(tipo, ventaId, autorizacionId, contenido);
    const guardado = this.#almacen.trabajo(trabajoId);
    if (guardado !== null) {
      if (guardado.huella !== huella) throw new ErrorDelNodo('trabajo_reutilizado');
      return this.reintentar(trabajoId, { impresora_id: impresora.id });
    }
    this.#almacen.enTransaccion(() =>
      this.crear(trabajoId, tipo, impresora, contenido, huella, { titulo, venta_id: ventaId }),
    );
    return Trabajos.exigirImpreso(await this.imprimir(trabajoId));
  }

  async reintentar(trabajoId: string, cuerpo: unknown): Promise<Trabajo> {
    const lector = new Lector(cuerpo);
    const guardado = this.#almacen.trabajo(trabajoId);
    if (guardado === null) throw new ErrorDelNodo('no_encontrado');
    const enCurso = this.#enCurso.get(trabajoId);
    if (enCurso) return Trabajos.exigirImpreso(await enCurso);
    const { datos } = guardado;
    if (datos.estado === 'impreso') return datos;
    if (datos.estado === 'incierto') {
      if (lector.si('ya_salio'))
        return this.#almacen.enTransaccion(() => this.#darPorImpreso(datos));
      if (!lector.si('no_salio')) return Trabajos.exigirImpreso(datos);
    }
    const impresora = this.impresora(
      lector.opcional('impresora_id', (campo) => lector.entero(campo, 1)) ?? datos.impresora_id,
    );
    if (datos.tipo === 'abrir_cajon' && !impresora.abre_cajon) throw invalido('impresora_id');
    const cambio = impresora.id !== datos.impresora_id;
    this.#almacen.enTransaccion(() =>
      this.#almacen.guardarTrabajo({
        ...datos,
        estado: 'en_cola',
        codigo: null,
        detalle: null,
        impresora_id: impresora.id,
        impresora: impresora.nombre,
      }),
    );
    return Trabajos.exigirImpreso(await this.imprimir(trabajoId, cambio));
  }

  imprimir(trabajoId: string, enOtra = false): Promise<Trabajo> {
    const enCurso = this.#enCurso.get(trabajoId);
    if (enCurso) return enCurso;
    const { datos } = this.#leer(trabajoId);
    const anterior = this.#filas.get(datos.impresora_id) ?? Promise.resolve();
    const turno = anterior
      .then(() => this.#ejecutar(trabajoId, enOtra))
      .finally(() => this.#enCurso.delete(trabajoId));
    this.#enCurso.set(trabajoId, turno);
    this.#filas.set(
      datos.impresora_id,
      turno.catch(() => undefined),
    );
    return turno;
  }

  async comprobarImpresoras(): Promise<void> {
    const { impresoras } = this.#almacen.configuracion();
    await Promise.all(
      impresoras.map(async (impresora) => {
        const anterior = this.#filas.get(impresora.id) ?? Promise.resolve();
        const revision = anterior.then(async () => {
          if (!this.#apagado())
            this.estados.set(impresora.id, await estadoDe(impresora, this.#esperas));
        });
        this.#filas.set(impresora.id, revision);
        await revision;
      }),
    );
  }

  static exigirImpreso(trabajo: Trabajo): Trabajo {
    if (trabajo.estado === 'impreso') return trabajo;
    throw new ErrorDelNodo(
      (trabajo.codigo ?? 'error_interno') as Codigo,
      { trabajo },
      trabajo.detalle ?? undefined,
    );
  }

  #leer(trabajoId: string) {
    const guardado = this.#almacen.trabajo(trabajoId);
    if (guardado === null) throw new ErrorDelNodo('no_encontrado');
    return guardado;
  }

  async #ejecutar(trabajoId: string, enOtra: boolean): Promise<Trabajo> {
    const { datos, contenido } = this.#leer(trabajoId);
    if (this.#apagado() || datos.estado !== 'en_cola') return datos;
    let actual = datos;
    try {
      const impresora = this.impresora(datos.impresora_id);
      const comanda = datos.comanda_id === null ? null : this.#almacen.comanda(datos.comanda_id);
      const bytes = bytesDe(
        datos.tipo,
        comanda === null ? contenido : { ...contenido, comanda },
        impresora,
        this.#almacen.configuracion(),
      );
      const empezar = () => {
        if (this.#apagado()) throw new FalloDeImpresion('nodo_reiniciado');
        actual = this.#almacen.enTransaccion(() =>
          this.#almacen.guardarTrabajo({ ...datos, estado: 'imprimiendo' }),
        );
      };
      await enviarA(impresora, bytes, empezar, this.#esperas);
      this.estados.set(datos.impresora_id, 'lista');
    } catch (motivo) {
      if (this.#apagado()) return actual;
      const codigo =
        motivo instanceof FalloDeImpresion
          ? motivo.codigo
          : motivo instanceof ErrorDelNodo
            ? motivo.codigo
            : actual.estado === 'imprimiendo'
              ? 'impresion_incierta'
              : 'error_interno';
      this.estados.set(datos.impresora_id, ESTADO_DEL_FALLO[codigo] ?? 'sin_comprobar');
      return this.#almacen.enTransaccion(() => this.#fallar(actual, codigo, enOtra));
    }
    if (this.#apagado()) return actual;
    return this.#almacen.enTransaccion(() => this.#darPorImpreso(actual, enOtra));
  }

  #fallar(trabajo: Trabajo, codigo: Codigo, enOtra = false): Trabajo {
    const fallido = this.#almacen.guardarTrabajo({
      ...trabajo,
      estado: codigo === 'impresion_incierta' ? 'incierto' : 'error',
      codigo,
      detalle: detalleDeImpresion(codigo, trabajo.impresora),
      intentos: trabajo.intentos + 1,
    });
    this.#anotar(fallido, 'error', enOtra);
    this.#avisarComanda(fallido);
    return fallido;
  }

  #darPorImpreso(trabajo: Trabajo, enOtra = false): Trabajo {
    const confirmado = trabajo.estado === 'incierto';
    const impreso = this.#almacen.guardarTrabajo({
      ...trabajo,
      estado: 'impreso',
      codigo: null,
      detalle: null,
      intentos: trabajo.intentos + (confirmado ? 0 : 1),
      impreso_en: new Date().toISOString(),
    });
    if (!confirmado) this.#anotar(impreso, 'impresa', enOtra);
    this.#avisarComanda(impreso);
    return impreso;
  }

  #anotar(trabajo: Trabajo, resultado: 'impresa' | 'error', enOtra: boolean): void {
    if (trabajo.comanda_id === null) return;
    this.#almacen.anotarImpresion({
      trabajo_id: trabajo.trabajo_id,
      comanda_id: trabajo.comanda_id,
      intento: trabajo.intentos,
      impresora_id: trabajo.impresora_id,
      resultado: resultado === 'impresa' && enOtra ? 'reintento_otra' : resultado,
      error: trabajo.codigo,
      ocurrido_en: trabajo.impreso_en ?? new Date().toISOString(),
    });
  }

  #avisarComanda({ comanda_id, estado, impreso_en }: Trabajo): void {
    const comanda = comanda_id === null ? null : this.#almacen.comanda(comanda_id);
    if (comanda === null) return;
    const salio = estado === 'impreso' && comanda.recibida_en === null;
    const recibida: Comanda = salio ? { ...comanda, recibida_en: impreso_en } : comanda;
    this.#almacen.guardarComanda(recibida);
    const cuenta = salio ? this.#almacen.cuenta(comanda.venta_id) : null;
    if (cuenta === null || comanda.es_anulacion) return;
    const suyas = new Set(comanda.items.map(({ linea_id }) => linea_id));
    for (const { recibida_en, es_anulacion, items } of this.#almacen.comandasDe(cuenta.venta_id)) {
      if (recibida_en === null && !es_anulacion)
        for (const { linea_id } of items) suyas.delete(linea_id);
    }
    if (!cuenta.lineas.some(({ id, envio }) => suyas.has(id) && envio === 'en_envio')) return;
    this.#almacen.guardarCuenta({
      ...cuenta,
      lineas: cuenta.lineas.map((linea) =>
        suyas.has(linea.id) && linea.envio === 'en_envio'
          ? { ...linea, envio: 'enviada', enviado_cocina_en: impreso_en }
          : linea,
      ),
    });
  }
}
