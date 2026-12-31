import { RUTAS } from '../api/rutas';
import type { DefinicionDeCampo } from '../formulario/campos';
import { FormularioConLineas } from '../insumos/FormularioConLineas';
import { comoLinea, lineaVacia } from '../insumos/lineas';
import { CANTIDAD, precio } from './RegistrarCompra';
import type { OrdenCompleta } from './tipos';

const CAMPOS: readonly DefinicionDeCampo[] = [
  {
    clave: 'proveedor_id',
    etiqueta: 'Proveedor',
    tipo: 'relacion',
    recurso: 'proveedores',
    obligatorio: true,
  },
  { clave: 'entrega_en', etiqueta: 'Cuándo debe llegar', tipo: 'fecha' },
];
const NOTA: readonly DefinicionDeCampo[] = [
  { clave: 'nota', etiqueta: 'Nota', tipo: 'parrafo', maximo: 500 },
];
const DE_LINEA = [CANTIDAD, precio('Precio con IGV', 'precio_unit_cent')];

export function FormularioDeOrden({
  local,
  orden,
  alCerrar,
  alTerminar,
}: {
  local: string;
  orden?: OrdenCompleta;
  alCerrar: () => void;
  alTerminar: (orden: OrdenCompleta) => void;
}) {
  return (
    <FormularioConLineas
      titulo={
        orden === undefined ? 'Nueva orden de compra' : `Editar la orden ${String(orden.numero)}`
      }
      campos={() => CAMPOS}
      inicial={{
        proveedor_id: orden === undefined ? '' : String(orden.proveedor_id),
        entrega_en: orden?.entrega_en ?? '',
        nota: orden?.nota ?? '',
      }}
      camposDeLinea={() => DE_LINEA}
      lineasIniciales={
        orden === undefined
          ? [lineaVacia(DE_LINEA)]
          : orden.lineas.map((linea) => comoLinea(DE_LINEA, { ...linea }))
      }
      agregar="Agregar otro insumo"
      despues={NOTA}
      metodo={orden === undefined ? 'crear' : 'modificar'}
      ruta={
        orden === undefined
          ? RUTAS.ordenesDeCompra.ruta
          : `${RUTAS.ordenesDeCompra.ruta}/${String(orden.id)}`
      }
      cuerpoDe={(valores, lineas) => ({
        ...valores,
        ...(orden === undefined ? { local_id: Number(local) } : {}),
        lineas,
      })}
      aviso={orden === undefined ? 'La orden se guardó.' : 'La orden se actualizó.'}
      alCerrar={alCerrar}
      alTerminar={(respuesta) => {
        alTerminar(respuesta as OrdenCompleta);
      }}
    />
  );
}
