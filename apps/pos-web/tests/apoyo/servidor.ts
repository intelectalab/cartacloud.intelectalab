import { maestrosDePrueba } from './datos';

interface OperacionRecibida {
  operacion_uuid: string;
  tipo: string;
  secuencia_local: number;
  depende_de: string[];
  datos: Record<string, unknown>;
}
interface Resultado {
  operacion_uuid: string;
  resultado: string;
  motivo?: string;
  detalle?: string;
  respuesta?: unknown;
}

const aSerpiente = (nombre: string) => nombre.replace(/[A-Z]/g, (l) => `_${l.toLowerCase()}`);

const responder = (cuerpo: unknown, status = 200) =>
  new Response(JSON.stringify(cuerpo), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });

export class ServidorDePrueba {
  hora = () => Date.parse('2026-12-31T18:00:00Z');
  conRed = true;
  cortarDespuesDe: number | null = null;
  perderRespuesta = false;
  detenerEn: string | null = null;
  revocado = false;
  falla: number | null = null;
  cajaId = 1;
  series = [
    { id: 1, tipo: '01', serie: 'F001', ultimo_correlativo_recibido: 0, estado: 'activa' },
    { id: 2, tipo: '03', serie: 'B001', ultimo_correlativo_recibido: 0, estado: 'activa' },
  ];
  turnoAbierto: Record<string, unknown>[] = [];
  pedidos: Record<string, unknown>[] = [];
  readonly resultados = new Map<string, Resultado>();
  readonly recibidas: OperacionRecibida[] = [];
  readonly lotes: number[] = [];
  readonly enCola: number[] = [];

  aplicadas = (tipo: string) => this.recibidas.filter((operacion) => operacion.tipo === tipo);

  numeros = () =>
    this.aplicadas('comprobante.emitir').map(
      ({ datos }) => `${String(datos['serie'])}-${String(datos['correlativo'])}`,
    );

  buscar = async (direccion: string, opciones: RequestInit): Promise<Response> => {
    await Promise.resolve();
    if (!this.conRed) throw new TypeError('Failed to fetch');
    if (this.falla !== null) return responder({}, this.falla);
    if (direccion.endsWith('/v1/dispositivos/registro')) return this.registrar(opciones);
    if (direccion.endsWith('/v1/sync/carga')) return this.recibir(opciones);
    if (direccion.includes('/v1/sync/descarga')) return this.entregar();
    throw new Error(`Ruta inesperada: ${direccion}`);
  };

  private registrar(opciones: RequestInit): Response {
    const { codigo_enlace: codigo } = JSON.parse(opciones.body as string) as {
      codigo_enlace: string;
    };
    if (codigo !== 'ABCD-1234') {
      return responder(
        {
          type: 'x',
          title: 'El código ya no sirve',
          status: 410,
          codigo: 'codigo_vencido',
          detalle: 'Pide uno nuevo.',
        },
        410,
      );
    }
    return responder(
      {
        dispositivo_id: crypto.randomUUID(),
        token: 'secreto',
        modo: 'caja',
        local_id: 1,
        caja_id: this.cajaId,
        hora_servidor: new Date(this.hora()).toISOString(),
      },
      201,
    );
  }

  private recibir(opciones: RequestInit): Response {
    const { operaciones, en_cola: enCola } = JSON.parse(opciones.body as string) as {
      en_cola: number;
      operaciones: OperacionRecibida[];
    };
    this.lotes.push(operaciones.length);
    this.enCola.push(enCola);
    const secuencias = operaciones.map((operacion) => operacion.secuencia_local);
    if (
      operaciones.length > 200 ||
      secuencias.some((s, i) => i > 0 && s <= (secuencias[i - 1] ?? 0))
    )
      return responder({ codigo: 'datos_invalidos' }, 422);
    let detenido = false;
    const resultados = operaciones.map((operacion, i) => {
      if (this.cortarDespuesDe !== null && i >= this.cortarDespuesDe) {
        this.conRed = false;
        this.cortarDespuesDe = null;
        throw new TypeError('Failed to fetch');
      }
      detenido ||= operacion.tipo === this.detenerEn;
      return detenido
        ? { operacion_uuid: operacion.operacion_uuid, resultado: 'pendiente' }
        : this.procesar(operacion);
    });
    if (this.perderRespuesta) {
      this.perderRespuesta = false;
      throw new TypeError('Failed to fetch');
    }
    return responder({
      resultados,
      hora_servidor: new Date(this.hora()).toISOString(),
      equipo: this.revocado ? 'revocado' : 'activo',
    });
  }

  private procesar(operacion: OperacionRecibida): Resultado {
    const previo = this.resultados.get(operacion.operacion_uuid);
    if (previo) {
      return previo.resultado === 'aceptada' ? { ...previo, resultado: 'repetida' } : previo;
    }
    const motivo = this.motivoDeRechazo(operacion);
    const resultado: Resultado =
      motivo === null
        ? {
            operacion_uuid: operacion.operacion_uuid,
            resultado: 'aceptada',
            respuesta: { orden: this.recibidas.length },
          }
        : {
            operacion_uuid: operacion.operacion_uuid,
            resultado: 'rechazada',
            motivo,
            detalle: 'La serie es de otra caja',
          };
    this.resultados.set(operacion.operacion_uuid, resultado);
    if (motivo === null) this.recibidas.push(operacion);
    return resultado;
  }

  private motivoDeRechazo({ tipo, datos, depende_de }: OperacionRecibida): string | null {
    if (depende_de.some((uuid) => this.resultados.get(uuid)?.resultado !== 'aceptada')) {
      return 'dependencia_rechazada';
    }
    if (tipo !== 'comprobante.emitir') return null;
    if (this.numeros().includes(`${String(datos['serie'])}-${String(datos['correlativo'])}`)) {
      return 'correlativo_repetido';
    }
    return this.series.some(({ serie }) => serie === datos['serie']) ? null : 'serie_ajena';
  }

  private async entregar(): Promise<Response> {
    if (this.revocado) return responder({ codigo: 'dispositivo_revocado' }, 403);
    const entidades: Record<string, unknown[]> = {
      serie_comprobante: this.series,
      turno_caja: this.turnoAbierto,
      pedido_del_dia: this.pedidos,
    };
    for (const { entidad, datos } of await maestrosDePrueba(this.cajaId)) {
      (entidades[entidad] ??= []).push(this.enSerpiente(datos));
    }
    return responder({
      marca: 'm1',
      completa: true,
      hora_servidor: new Date(this.hora()).toISOString(),
      entidades,
    });
  }

  private enSerpiente(valor: object): object {
    return Object.fromEntries(
      Object.entries(valor).map(([clave, dato]: [string, unknown]) => [
        aSerpiente(clave),
        typeof dato === 'object' && dato !== null && !Array.isArray(dato)
          ? this.enSerpiente(dato)
          : dato,
      ]),
    );
  }
}
