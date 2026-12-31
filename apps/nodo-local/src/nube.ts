import { networkInterfaces } from 'node:os';
import type { Almacen } from './almacen.ts';
import { impresorasInstaladas } from './salidas/sistema.ts';
import type { Trabajos } from './trabajos.ts';
import type { Configuracion, Objeto } from './tipos.ts';

const ESPERA_MS = 15_000;
const POR_LOTE = 100;
const TERMINADOS = ['impreso', 'error', 'incierto'];
const RETIRADO = ['nodo_revocado', 'no_autorizado'];

interface Enlace {
  url: string;
  token: string;
  nodo_id: string;
}
interface Orden {
  orden_id: string;
  tipo: string;
  impresora_id: number;
}
interface Contacto {
  marca: string;
  configuracion?: Configuracion;
  ordenes: Orden[];
}

export class FalloDeNube extends Error {
  estado: number;
  codigo: string | null;

  constructor(mensaje: string, estado = 0, codigo: string | null = null) {
    super(mensaje);
    this.estado = estado;
    this.codigo = codigo;
  }
}

const ipDelLocal = (): string | null =>
  Object.values(networkInterfaces())
    .flat()
    .find((red) => red?.family === 'IPv4' && !red.internal)?.address ?? null;

async function enviar(url: string, token: string | null, cuerpo: Objeto): Promise<Objeto> {
  let respuesta: Response;
  try {
    respuesta = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        ...(token === null ? {} : { Authorization: `Bearer ${token}` }),
      },
      body: JSON.stringify(cuerpo),
      signal: AbortSignal.timeout(ESPERA_MS),
      redirect: 'error',
    });
  } catch {
    throw new FalloDeNube(
      'No hay conexión con CartaCloud. Revisa el internet y vuelve a intentarlo.',
    );
  }
  const datos = (await respuesta.json().catch(() => ({}))) as Objeto;
  if (!respuesta.ok) {
    const detalle =
      typeof datos['detalle'] === 'string'
        ? datos['detalle']
        : 'CartaCloud no respondió bien. Vuelve a intentarlo.';
    throw new FalloDeNube(
      detalle,
      respuesta.status,
      typeof datos['codigo'] === 'string' ? datos['codigo'] : null,
    );
  }
  return datos;
}

export class Nube {
  conectada = false;
  #almacen: Almacen;
  #trabajos: Trabajos;
  #version: string;
  #enCurso: Promise<void> | null = null;

  constructor(almacen: Almacen, trabajos: Trabajos, version: string) {
    this.#almacen = almacen;
    this.#trabajos = trabajos;
    this.#version = version;
  }

  enlace(): Enlace | null {
    return this.#almacen.leer('enlace') as Enlace | null;
  }

  async registrar(url: string, codigo: string): Promise<void> {
    const base = new URL(url);
    const enEstaPc = ['127.0.0.1', 'localhost'].includes(base.hostname);
    if (base.protocol !== 'https:' && !enEstaPc)
      throw new FalloDeNube('La dirección de CartaCloud debe empezar con https.');
    const datos = await enviar(new URL('/v1/nodo/registro', base).href, null, {
      codigo_enlace: codigo,
      version: this.#version,
    });
    this.#almacen.enTransaccion(() => {
      this.#almacen.guardar('enlace', {
        url: base.origin,
        token: datos['token'],
        nodo_id: datos['nodo_id'],
      });
      this.#almacen.guardar('revocado', false);
      this.#almacen.guardar('marca', null);
    });
  }

  sincronizar(): Promise<void> {
    this.#enCurso ??= this.#sincronizar().finally(() => {
      this.#enCurso = null;
    });
    return this.#enCurso;
  }

  async terminar(): Promise<void> {
    await this.#enCurso?.catch(() => undefined);
  }

  async #sincronizar(): Promise<void> {
    const enlace = this.enlace();
    if (enlace === null || this.#almacen.leer('revocado') === true) return;
    try {
      const rechazo = await this.#subirComandas(enlace).then(
        () => null,
        (motivo: unknown) => {
          if (motivo instanceof FalloDeNube && motivo.estado > 0) return motivo;
          throw motivo;
        },
      );
      if (await this.#contactar(enlace)) await this.#contactar(enlace);
      if (rechazo !== null) throw rechazo;
      this.conectada = true;
    } catch (motivo) {
      this.conectada = false;
      if (!(motivo instanceof FalloDeNube)) throw motivo;
      if (motivo.codigo !== null && RETIRADO.includes(motivo.codigo))
        this.#almacen.guardar('revocado', true);
    }
  }

  #resultados(): Objeto[] {
    return (this.#almacen.leer('resultados') as Objeto[] | null) ?? [];
  }

  async #contactar({ url, token }: Enlace): Promise<boolean> {
    const resultados = this.#resultados();
    const contacto = (await enviar(`${url}/v1/nodo/contacto`, token, {
      version: this.#version,
      ip_local: ipDelLocal(),
      marca: this.#almacen.leer('marca'),
      impresoras: [...this.#trabajos.estados].map(([id, estado]) => ({ id, estado })),
      impresoras_del_sistema: await impresorasInstaladas(),
      resultados,
    })) as unknown as Contacto;
    this.#almacen.enTransaccion(() => {
      if (contacto.configuracion) this.#almacen.guardarConfiguracion(contacto.configuracion);
      this.#almacen.guardar('marca', contacto.marca);
      this.#almacen.guardar('ultimo_contacto', new Date().toISOString());
      const enviados = new Set(resultados.map((uno) => uno['orden_id']));
      this.#almacen.guardar(
        'resultados',
        this.#resultados().filter((uno) => !enviados.has(uno['orden_id'])),
      );
    });
    for (const orden of contacto.ordenes) await this.#cumplir(orden);
    return this.#resultados().length > 0;
  }

  async #cumplir({ orden_id, tipo, impresora_id }: Orden): Promise<void> {
    if (tipo !== 'probar_impresora') return;
    const impresora = this.#almacen
      .configuracion()
      .impresoras.find(({ id }) => id === impresora_id);
    let resultado: Objeto = {
      orden_id,
      estado: 'error',
      detalle: 'La impresora ya no está en el local.',
    };
    if (impresora) {
      if (this.#almacen.trabajo(orden_id) === null) {
        this.#almacen.enTransaccion(() =>
          this.#trabajos.crear(orden_id, 'prueba', impresora, {}, orden_id, {
            titulo: `Prueba, ${impresora.nombre}`,
          }),
        );
      }
      const { estado, detalle } = await this.#trabajos.imprimir(orden_id);
      if (!TERMINADOS.includes(estado)) return;
      resultado = { orden_id, estado, detalle };
    }
    this.#almacen.guardar('resultados', [
      ...this.#resultados().filter((uno) => uno['orden_id'] !== orden_id),
      resultado,
    ]);
  }

  async #subirComandas({ url, token }: Enlace): Promise<void> {
    for (;;) {
      const lote = this.#almacen.porSubir(POR_LOTE);
      if (lote.comandas.length === 0 && lote.impresiones.length === 0) return;
      await enviar(`${url}/v1/nodo/comandas`, token, {
        comandas: lote.comandas.map(({ comanda }) => comanda),
        impresiones: lote.impresiones.map(({ id, ...impresion }) => impresion),
      });
      this.#almacen.marcarSubido(lote);
    }
  }
}
