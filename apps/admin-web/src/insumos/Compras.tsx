import { Plus, ShoppingCart } from 'lucide-react';
import { useState } from 'react';
import { useNavigate } from 'react-router';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { useConFiltros, useFiltros } from '../estructura/filtros';
import type { Borrador, DefinicionDeCampo } from '../formulario/campos';
import { fechaCorta, soles } from '../util/formato';
import { FormularioConLineas } from './FormularioConLineas';
import { lineaVacia, type CampoDeLinea } from './lineas';
import { COMPROBANTES_DE_COMPRA, nombreDeOpcion, type Compra } from './tipos';

const PRECIO_MAXIMO = 1000000000;
const CABECERA: readonly DefinicionDeCampo[] = [
  {
    clave: 'proveedor_id',
    etiqueta: 'Proveedor',
    tipo: 'relacion',
    recurso: 'proveedores',
    obligatorio: true,
  },
  {
    clave: 'tipo_comprobante',
    etiqueta: 'Comprobante',
    tipo: 'lista',
    opciones: COMPROBANTES_DE_COMPRA,
    obligatorio: true,
    mitad: true,
  },
];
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

const CANTIDAD: CampoDeLinea = {
  clave: 'cantidad_compra_mil',
  etiqueta: () => 'Cantidad',
  decimales: 3,
  maximo: 1000000000,
  unidad: (insumo) => insumo?.unidad_compra ?? '',
};
const precio = (etiqueta: string): CampoDeLinea => ({
  clave: 'precio_unit_compra_cent',
  etiqueta: () => etiqueta,
  decimales: 2,
  maximo: PRECIO_MAXIMO,
  desdeCero: true,
  unidad: (insumo) => (insumo ? `soles por ${insumo.unidad_compra}` : 'soles'),
});
const IGV: CampoDeLinea = {
  ...precio('IGV incluido'),
  clave: 'igv_unit_compra_cent',
};

const esFactura = (borrador: Borrador) => borrador['tipo_comprobante'] === 'factura';
const camposDe = (borrador: Borrador) => [
  ...CABECERA,
  ...(borrador['tipo_comprobante'] === 'sin_comprobante' ? [] : [NUMERO]),
  ...(esFactura(borrador) ? [CREDITO] : []),
];
const lineasDe = (borrador: Borrador) =>
  esFactura(borrador)
    ? [CANTIDAD, precio('Precio con IGV'), IGV]
    : [CANTIDAD, precio('Precio pagado')];

export function Compras({ local }: { local: string }) {
  const { desde, hasta } = useFiltros();
  const navegar = useNavigate();
  const conFiltros = useConFiltros();
  const [creando, setCreando] = useState(false);
  return (
    <>
      <TablaPorCursor<Compra>
        key={local}
        nombre="compras"
        ruta="recepciones"
        parametros={{ local_id: local, desde, hasta }}
        sinBusqueda="Elige las fechas arriba"
        icono={ShoppingCart}
        vacia="No hay compras en estas fechas"
        claveDe={({ id }) => String(id)}
        destinoDe={({ id }) => `/insumos/compras/${String(id)}`}
        columnas={[
          { id: 'fecha', titulo: 'Fecha', valor: ({ recibido_en }) => fechaCorta(recibido_en) },
          { id: 'proveedor', titulo: 'Proveedor', valor: ({ proveedor }) => proveedor },
          {
            id: 'comprobante',
            titulo: 'Comprobante',
            valor: ({ tipo_comprobante, doc_proveedor }) =>
              [nombreDeOpcion(COMPROBANTES_DE_COMPRA, tipo_comprobante), doc_proveedor]
                .filter(Boolean)
                .join(' '),
          },
          {
            id: 'total',
            titulo: 'Total',
            numerica: true,
            valor: ({ total_cent }) => soles(total_cent),
          },
        ]}
        accionPrincipal={
          <Boton
            icono={Plus}
            variante="principal"
            onClick={() => {
              setCreando(true);
            }}
          >
            Registrar compra
          </Boton>
        }
      />
      {creando && (
        <FormularioConLineas
          titulo="Registrar compra"
          campos={camposDe}
          inicial={{ tipo_comprobante: 'factura', da_credito_fiscal: true }}
          camposDeLinea={lineasDe}
          lineasIniciales={[lineaVacia([CANTIDAD, precio(''), IGV])]}
          agregar="Agregar otro insumo"
          ruta={RUTAS.recepciones.ruta}
          cuerpoDe={({ da_credito_fiscal: recupera, ...valores }, filas) => ({
            doc_proveedor: null,
            ...valores,
            local_id: Number(local),
            lineas: filas.map((fila) => ({
              igv_unit_compra_cent: 0,
              ...fila,
              ...(recupera === false ? { da_credito_fiscal: false } : {}),
            })),
          })}
          aviso="La compra se registró y el stock subió."
          alCerrar={() => {
            setCreando(false);
          }}
          alTerminar={(compra) => {
            void navegar(conFiltros(`/insumos/compras/${String((compra as Compra).id)}`));
          }}
        />
      )}
    </>
  );
}
