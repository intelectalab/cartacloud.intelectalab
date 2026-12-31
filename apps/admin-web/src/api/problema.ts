export interface DatosDelProblema {
  codigo: string;
  estado: number;
  titulo: string;
  detalle: string;
  campos?: Record<string, string>;
  referencia?: string;
  espera?: number;
  adicionales?: Record<string, unknown>;
}

export class ProblemaDeApi extends Error {
  readonly codigo: string;
  readonly estado: number;
  readonly titulo: string;
  readonly detalle: string;
  readonly campos: Record<string, string>;
  readonly referencia: string | undefined;
  readonly espera: number | undefined;
  readonly adicionales: Record<string, unknown>;

  constructor(datos: DatosDelProblema) {
    super(datos.codigo);
    this.name = 'ProblemaDeApi';
    this.codigo = datos.codigo;
    this.estado = datos.estado;
    this.titulo = datos.titulo;
    this.detalle = datos.detalle;
    this.campos = datos.campos ?? {};
    this.referencia = datos.referencia;
    this.espera = datos.espera;
    this.adicionales = datos.adicionales ?? {};
  }
}

export const sinConexion = () =>
  new ProblemaDeApi({
    codigo: 'sin_conexion',
    estado: 0,
    titulo: 'No hay conexión con CartaCloud',
    detalle: 'Revisa tu internet e inténtalo de nuevo.',
  });

export const respuestaInesperada = (estado: number) =>
  new ProblemaDeApi({
    codigo: 'respuesta_inesperada',
    estado,
    titulo: 'Algo no salió bien',
    detalle: 'Inténtalo de nuevo en unos minutos. Si sigue igual, avisa a soporte.',
  });

const esObjeto = (valor: unknown): valor is Record<string, unknown> =>
  typeof valor === 'object' && valor !== null && !Array.isArray(valor);

const texto = (valor: unknown, siFalta: string): string =>
  typeof valor === 'string' && valor !== '' ? valor : siFalta;

export function leerProblema(contenido: unknown, estado: number, espera?: number): ProblemaDeApi {
  if (!esObjeto(contenido) || typeof contenido['codigo'] !== 'string') {
    return respuestaInesperada(estado);
  }
  const { type: _tipo, title, status: _estado, codigo, detalle, campos, ...resto } = contenido;
  const { referencia, ...adicionales } = resto;
  return new ProblemaDeApi({
    codigo,
    estado,
    titulo: texto(title, 'No se pudo completar la operación'),
    detalle: texto(detalle, 'Inténtalo de nuevo en unos minutos.'),
    campos: esObjeto(campos)
      ? Object.fromEntries(
          Object.entries(campos).filter(
            (campo): campo is [string, string] => typeof campo[1] === 'string',
          ),
        )
      : {},
    espera,
    referencia: typeof referencia === 'string' ? referencia : undefined,
    adicionales,
  });
}
