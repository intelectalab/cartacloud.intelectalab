import type { Cuenta, Linea } from '../datos/tipos';
import { opcionesDeLaLinea, platosParaCocina } from '../dominio/combos';
import type { AjusteDeCuenta, AjusteDeLinea, CuentaDelNodo, LineaDelNodo } from './tipos';

export const enElNodo = ({ id, parteDe }: Pick<Linea, 'id' | 'parteDe'>): string => parteDe ?? id;

export function ajusteDeLinea({
  id,
  parteDe,
  cantidadMil,
  descuento,
  cortesia,
  autorizaciones,
}: Linea): AjusteDeLinea | null {
  if (descuento === null && cortesia === null && autorizaciones.length === 0) return null;
  return {
    descuento,
    cortesia:
      cortesia === null
        ? null
        : { ...cortesia, parte: parteDe === null ? null : { lineaId: id, cantidadMil } },
    autorizaciones,
  };
}

export const ajusteDeCuenta = ({
  descuento,
  autorizaciones,
  cupones,
}: Pick<Cuenta, 'descuento' | 'autorizaciones' | 'cupones'>): AjusteDeCuenta | null =>
  descuento === null && cupones.length === 0 ? null : { descuento, autorizaciones, cupones };

export const lineaParaElNodo = (linea: Linea, cajaId: number | null) => ({
  id: linea.id,
  producto_id: linea.productoId,
  nombre: linea.nombre,
  cantidad_mil: linea.cantidadMil,
  precio_cent: linea.precioCent,
  modificadores: opcionesDeLaLinea(linea).map(({ modificadorId, nombre, precioCent }) => ({
    modificador_id: modificadorId,
    nombre,
    precio_cent: precioCent,
  })),
  nota: linea.nota,
  afectacion_igv: linea.afectacionIgv,
  aplica_icbper: linea.aplicaIcbper,
  area_preparacion_id: linea.areaPreparacionId,
  componentes: platosParaCocina(linea),
  descuento: ajusteDeLinea(linea),
  datos: { cajaId, componentes: linea.componentes, modificadores: linea.modificadores },
});

function lineasDesde(recibida: LineaDelNodo): { vigentes: Linea[]; anulada: Linea | null } {
  const { cantidadAnuladaMil, descuento: ajuste, datos, envio: _envio, ...comunes } = recibida;
  const linea: Linea = {
    ...comunes,
    modificadores: datos?.modificadores ?? recibida.modificadores,
    componentes: datos?.componentes ?? [],
    parteDe: null,
    descuento: ajuste?.descuento ?? null,
    cortesia: null,
    autorizaciones: ajuste?.autorizaciones ?? [],
  };
  const quedaMil = recibida.cantidadMil - cantidadAnuladaMil;
  if (quedaMil <= 0) return { vigentes: [], anulada: linea };
  const actual = { ...linea, cantidadMil: quedaMil };
  if (!ajuste?.cortesia) return { vigentes: [actual], anulada: null };
  const { parte, ...cortesia } = ajuste.cortesia;
  if (parte === null || parte.cantidadMil >= quedaMil) {
    return { vigentes: [{ ...actual, descuento: null, cortesia }], anulada: null };
  }
  return {
    vigentes: [
      { ...actual, cantidadMil: quedaMil - parte.cantidadMil },
      {
        ...actual,
        id: parte.lineaId,
        parteDe: linea.id,
        cantidadMil: parte.cantidadMil,
        descuento: null,
        cortesia,
      },
    ],
    anulada: null,
  };
}

export const sigueAbierta = ({ estado }: CuentaDelNodo): boolean =>
  estado === 'abierta' || estado === 'en_cobro';

export function cuentaDesdeElNodo(recibida: CuentaDelNodo): Cuenta {
  const lineas = recibida.lineas.map(lineasDesde);
  return {
    id: recibida.ventaId,
    estado: 'abierta',
    canal: recibida.canal,
    mesaId: recibida.mesaId,
    mesasUnidas: recibida.mesasUnidas,
    numeroPedido: recibida.numeroPedido,
    turnoId: '',
    diaOperativo: recibida.diaOperativo,
    abiertaEn: recibida.abiertaEn,
    abiertaPor: recibida.mozoId,
    porCobrarDesde: recibida.porCobrarDesde,
    lineas: lineas.flatMap(({ vigentes }) => vigentes),
    descuento: recibida.descuento?.descuento ?? null,
    cobradaEn: null,
    pagos: [],
    totalCent: null,
    operacionUuid: null,
    anulacion: null,
    nodo: {
      version: recibida.version,
      cajaId: recibida.lineas.find(({ datos }) => datos !== null)?.datos?.cajaId ?? null,
      enCobro: recibida.enCobro,
    },
    anuladas: lineas.flatMap(({ anulada }) => anulada ?? []),
    platosAnulados: recibida.anulaciones,
    autorizaciones: recibida.descuento?.autorizaciones ?? [],
    cupones: recibida.descuento?.cupones ?? [],
  };
}
