import { usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { PanelLateral } from '../componentes/Dialogo';
import { SegunConsulta } from '../componentes/Estados';
import { deEntero, type Borrador, type DefinicionDeCampo } from '../formulario/campos';
import { FormularioCorto } from '../formulario/FormularioCorto';
import type { Cotizacion, Linea } from './tipos';

interface PlatoOfrecido {
  producto_id: number;
  nombre: string;
  precio_cent: number | null;
}

const ESPECIAL = 'especial';
const MILESIMOS_POR_CENTIMO = 1000;

const DESCRIPCION: DefinicionDeCampo = {
  clave: 'descripcion',
  etiqueta: 'Qué se servirá',
  tipo: 'texto',
  obligatorio: true,
  maximo: 300,
};
const CANTIDAD: DefinicionDeCampo = {
  clave: 'cantidad_mil',
  etiqueta: 'Cantidad',
  tipo: 'decimal',
  decimales: 3,
  maximo: 10000000,
  obligatorio: true,
  mitad: true,
};
const PRECIO: DefinicionDeCampo = {
  clave: 'precio_unit_cent',
  etiqueta: 'Precio por unidad',
  tipo: 'decimal',
  decimales: 2,
  maximo: 100000000,
  unidad: 'soles',
  obligatorio: true,
  mitad: true,
  ayuda: 'Con impuestos incluidos.',
};
const COSTO: DefinicionDeCampo = {
  clave: 'costo_cent',
  etiqueta: 'Costo por unidad',
  tipo: 'decimal',
  decimales: 2,
  maximo: 100000000,
  unidad: 'soles',
  ayuda: 'Solo lo ve quien puede ver costos. Sin este dato no se calcula el margen.',
};

export function FormularioDePlato({
  cotizacion,
  linea,
  alCerrar,
  alTerminar,
}: {
  cotizacion: Cotizacion;
  linea?: Linea;
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const base = `${RUTAS.cotizaciones.ruta}/${String(cotizacion.id)}`;
  const consulta = usePeticion('cotizaciones', `${base}/platos`, (cliente, senal) =>
    cliente.leer<{ datos: PlatoOfrecido[] }>(`${base}/platos`, {}, senal),
  );
  const veCostos = cotizacion.costos !== null;
  const propios = [DESCRIPCION, CANTIDAD, PRECIO, ...(veCostos ? [COSTO] : [])];
  const cuerpoDe = ({ costo_cent: costo, plato, ...valores }: Record<string, unknown>) => ({
    ...valores,
    ...(typeof plato === 'string' && plato !== ESPECIAL ? { producto_id: Number(plato) } : {}),
    ...(typeof costo === 'number' ? { costo_unit_mc: costo * MILESIMOS_POR_CENTIMO } : {}),
    ...(costo === null && linea !== undefined ? { costo_unit_mc: null } : {}),
  });

  if (linea !== undefined) {
    const costo = linea.costo_unit_mc;
    return (
      <FormularioCorto
        titulo={`Editar ${linea.descripcion}`}
        campos={linea.producto_id === null ? propios : [CANTIDAD, PRECIO]}
        inicial={{
          ...linea,
          costo_cent: typeof costo === 'number' ? Math.round(costo / MILESIMOS_POR_CENTIMO) : null,
        }}
        metodo="modificar"
        ruta={`${base}/lineas/${String(linea.id)}`}
        hecho="El plato quedó actualizado."
        cuerpoDe={cuerpoDe}
        alCerrar={alCerrar}
        alTerminar={alTerminar}
      />
    );
  }
  if (consulta.tipo !== 'lista') {
    return (
      <PanelLateral titulo="Agregar plato" alCerrar={alCerrar}>
        <SegunConsulta consulta={consulta} espera="Tus platos aparecerán aquí">
          {() => null}
        </SegunConsulta>
      </PanelLateral>
    );
  }
  const { datos: platos } = consulta.datos;
  const PLATO: DefinicionDeCampo = {
    clave: 'plato',
    etiqueta: 'Plato',
    tipo: 'lista',
    obligatorio: true,
    opciones: [
      { valor: ESPECIAL, nombre: 'Plato especial del evento' },
      ...platos.map(({ producto_id, nombre }) => ({ valor: String(producto_id), nombre })),
    ],
  };
  return (
    <FormularioCorto
      titulo="Agregar plato"
      campos={({ plato }) => [
        PLATO,
        ...(plato === ESPECIAL
          ? propios
          : plato === undefined || plato === ''
            ? []
            : [CANTIDAD, PRECIO]),
      ]}
      ruta={`${base}/lineas`}
      hecho="El plato quedó en la cotización."
      guardar="Agregar"
      cuerpoDe={cuerpoDe}
      alElegir={(clave, valor): Borrador => {
        if (clave !== 'plato') return {};
        const precio = platos.find(({ producto_id }) => String(producto_id) === valor)?.precio_cent;
        return {
          cantidad_mil: String(cotizacion.personas),
          precio_unit_cent: typeof precio === 'number' ? deEntero(precio, 2) : '',
        };
      }}
      alCerrar={alCerrar}
      alTerminar={alTerminar}
    />
  );
}
