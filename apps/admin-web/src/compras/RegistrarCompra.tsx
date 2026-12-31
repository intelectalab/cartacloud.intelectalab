import { useNavigate } from 'react-router';
import { RUTAS } from '../api/rutas';
import { useConFiltros } from '../estructura/filtros';
import { deEntero, type Borrador, type DefinicionDeCampo } from '../formulario/campos';
import { FormularioConLineas } from '../insumos/FormularioConLineas';
import { lineaVacia, type CampoDeLinea } from '../insumos/lineas';
import { COMPROBANTES_DE_COMPRA, type Compra } from '../insumos/tipos';
import { camposDePago, leerPago, useCajasAbiertas } from './pago';
import type { OrdenCompleta } from './tipos';

const PRECIO_MAXIMO = 1000000000;
const PROVEEDOR: DefinicionDeCampo = {
  clave: 'proveedor_id',
  etiqueta: 'Proveedor',
  tipo: 'relacion',
  recurso: 'proveedores',
  obligatorio: true,
};
const COMPROBANTE: DefinicionDeCampo = {
  clave: 'tipo_comprobante',
  etiqueta: 'Comprobante',
  tipo: 'lista',
  opciones: COMPROBANTES_DE_COMPRA,
  obligatorio: true,
  mitad: true,
};
const NUMERO: DefinicionDeCampo = {
  clave: 'doc_proveedor',
  etiqueta: 'Número',
  tipo: 'texto',
  maximo: 30,
  mitad: true,
};
const CREDITO: DefinicionDeCampo = {
  clave: 'da_credito_fiscal',
  etiqueta: 'Recuperas el IGV de esta compra',
  tipo: 'interruptor',
  ayuda: 'Si lo recuperas, el IGV no suma al costo. Si no estás seguro, consulta con tu contador.',
};
const PAGADA: DefinicionDeCampo = {
  clave: 'pagada',
  etiqueta: 'Ya la pagaste',
  tipo: 'interruptor',
  ayuda: 'Si no, queda en Por pagar con los días de crédito del proveedor.',
};

export const CANTIDAD: CampoDeLinea = {
  clave: 'cantidad_compra_mil',
  etiqueta: () => 'Cantidad',
  decimales: 3,
  maximo: 1000000000,
  unidad: (insumo) => insumo?.unidad_compra ?? '',
};
export const precio = (etiqueta: string, clave = 'precio_unit_compra_cent'): CampoDeLinea => ({
  clave,
  etiqueta: () => etiqueta,
  decimales: 2,
  maximo: PRECIO_MAXIMO,
  desdeCero: true,
  unidad: (insumo) => (insumo ? `soles por ${insumo.unidad_compra}` : 'soles'),
});
const IGV = precio('IGV incluido', 'igv_unit_compra_cent');

const esFactura = (borrador: Borrador) => borrador['tipo_comprobante'] === 'factura';
const lineasDe = (borrador: Borrador) =>
  esFactura(borrador)
    ? [CANTIDAD, precio('Precio con IGV'), IGV]
    : [CANTIDAD, precio('Precio pagado')];

export function RegistrarCompra({
  local,
  orden,
  alCerrar,
}: {
  local: string;
  orden?: OrdenCompleta;
  alCerrar: () => void;
}) {
  const navegar = useNavigate();
  const conFiltros = useConFiltros();
  const cajas = useCajasAbiertas(local);
  const vacia = lineaVacia([CANTIDAD, precio(''), IGV]);
  const porLlegar = (orden?.lineas ?? [])
    .filter(({ falta_mil }) => falta_mil > 0)
    .map(({ insumo_id, falta_mil, precio_unit_cent }) => ({
      ...vacia,
      insumo_id: String(insumo_id),
      cantidad_compra_mil: deEntero(falta_mil, 3),
      precio_unit_compra_cent: deEntero(precio_unit_cent, 2),
    }));
  return (
    <FormularioConLineas
      titulo={orden === undefined ? 'Registrar compra' : `Recibir la orden ${String(orden.numero)}`}
      campos={(borrador) => [
        ...(orden === undefined ? [PROVEEDOR] : []),
        COMPROBANTE,
        ...(borrador['tipo_comprobante'] === 'sin_comprobante' ? [] : [NUMERO]),
        ...(esFactura(borrador) ? [CREDITO] : []),
      ]}
      inicial={{ tipo_comprobante: 'factura', da_credito_fiscal: true }}
      camposDeLinea={lineasDe}
      lineasIniciales={porLlegar.length === 0 ? [vacia] : porLlegar}
      agregar="Agregar otro insumo"
      despues={(borrador) => [
        PAGADA,
        ...(borrador['pagada'] === true ? camposDePago(borrador, cajas) : []),
      ]}
      ruta={RUTAS.recepciones.ruta}
      cuerpoDe={(
        { da_credito_fiscal: recupera, pagada, forma, referencia, turno_id, ...valores },
        filas,
      ) => ({
        doc_proveedor: null,
        ...valores,
        ...(orden === undefined
          ? {}
          : { proveedor_id: orden.proveedor_id, orden_compra_id: orden.id }),
        local_id: Number(local),
        ...(pagada === true ? { pago: leerPago({ forma, referencia, turno_id }) } : {}),
        lineas: filas.map((fila) => ({
          igv_unit_compra_cent: 0,
          ...fila,
          ...(recupera === false ? { da_credito_fiscal: false } : {}),
        })),
      })}
      aviso="La compra se registró y el stock subió."
      alCerrar={alCerrar}
      alTerminar={(compra) => {
        void navegar(conFiltros(`/compras/recibidas/${String((compra as Compra).id)}`));
      }}
    />
  );
}
