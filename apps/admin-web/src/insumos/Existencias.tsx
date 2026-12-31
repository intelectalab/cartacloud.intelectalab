import { PackageCheck, Warehouse } from 'lucide-react';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import type { Columna } from '../componentes/tabla/Tabla';
import { soles } from '../util/formato';
import { conUnidad, costoFino } from './cantidades';
import type { Existencia } from './tipos';

const ESTADOS: Record<Existencia['estado'], string | null> = {
  normal: null,
  bajo_minimo: 'bajo el mínimo',
  negativo: 'en negativo',
};

const COLUMNAS: readonly Columna<Existencia>[] = [
  {
    id: 'nombre',
    titulo: 'Insumo',
    valor: ({ nombre }) => nombre,
    insignia: ({ estado }) => ESTADOS[estado],
  },
  {
    id: 'cantidad',
    titulo: 'Tienes',
    numerica: true,
    valor: ({ cantidad_mil, unidad_consumo }) => conUnidad(cantidad_mil, unidad_consumo),
  },
  {
    id: 'minimo',
    titulo: 'Mínimo',
    numerica: true,
    valor: ({ stock_minimo_mil, unidad_consumo }) =>
      stock_minimo_mil === null ? 'Sin mínimo' : conUnidad(stock_minimo_mil, unidad_consumo),
  },
];

const DE_COSTO: readonly Columna<Existencia>[] = [
  {
    id: 'costo',
    titulo: 'Costo promedio',
    numerica: true,
    valor: ({ costo_promedio_mc, unidad_consumo }) =>
      costo_promedio_mc === null
        ? null
        : costo_promedio_mc === 0
          ? 'Sin costo'
          : `${costoFino(costo_promedio_mc)} por ${unidad_consumo}`,
  },
  {
    id: 'valor',
    titulo: 'Valor',
    numerica: true,
    valor: ({ valor_cent }) => (valor_cent === null ? null : soles(valor_cent)),
  },
];

const FALTA: Columna<Existencia> = {
  id: 'falta',
  titulo: 'Falta para el mínimo',
  numerica: true,
  valor: ({ stock_minimo_mil, cantidad_mil, unidad_consumo }) =>
    conUnidad((stock_minimo_mil ?? 0) - cantidad_mil, unidad_consumo),
};

export function Existencias({
  local,
  porComprar = false,
  conCostos,
}: {
  local: string;
  porComprar?: boolean;
  conCostos: boolean;
}) {
  return (
    <TablaPorCursor<Existencia>
      key={local}
      nombre={porComprar ? 'insumos por comprar' : 'stock'}
      ruta="existencias"
      parametros={{ local_id: local, por_comprar: porComprar ? 'true' : undefined }}
      icono={porComprar ? PackageCheck : Warehouse}
      vacia={porComprar ? 'No te falta nada por comprar' : 'El stock de este local aparecerá aquí'}
      claveDe={({ id }) => String(id)}
      destinoDe={({ id }) => `/insumos/lista/${String(id)}`}
      columnas={[...COLUMNAS, ...(porComprar ? [FALTA] : conCostos ? DE_COSTO : [])]}
    />
  );
}
