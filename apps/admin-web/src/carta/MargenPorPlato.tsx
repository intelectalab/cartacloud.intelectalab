import { Percent } from 'lucide-react';
import { useState } from 'react';
import { useConsulta } from '../api/contexto';
import { Vacio } from '../componentes/Estados';
import { ListaDesplegable } from '../componentes/ListaDesplegable';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { ElegirLocal } from '../personal/ElegirLocal';
import { porcentaje, soles } from '../util/formato';
import { SegunCarta } from './SegunCarta';

interface PlatoConMargen {
  producto_id: number;
  nombre: string;
  categoria: string | null;
  precio_cent: number;
  valor_venta_cent: number;
  con_receta: boolean;
  costo_cent: number | null;
  contribucion_cent: number | null;
  margen_bp: number | null;
  sin_costo: string[];
}

interface MargenDeLaCarta {
  lista_precio_id: number | null;
  listas: { id: number; nombre: string }[];
  platos: PlatoConMargen[];
}

const ESTADOS = [
  { valor: 'completo', nombre: 'Con margen' },
  { valor: 'sin_receta', nombre: 'Sin receta' },
  { valor: 'sin_costo', nombre: 'Falta un costo' },
];
const estadoDe = ({ con_receta, costo_cent }: PlatoConMargen): string =>
  !con_receta ? 'sin_receta' : costo_cent === null ? 'sin_costo' : 'completo';
const loQueFalta = (plato: PlatoConMargen): string =>
  plato.con_receta ? `Falta: ${plato.sin_costo.join(', ')}` : 'Sin receta';

const categoriasDe = (platos: readonly PlatoConMargen[]): string[] =>
  [...new Set(platos.flatMap(({ categoria }) => (categoria === null ? [] : [categoria])))].sort(
    (una, otra) => una.localeCompare(otra, 'es'),
  );

function Platos({ local }: { local: string }) {
  const { capacidades } = useSesion();
  const [lista, setLista] = useState<string | null>(null);
  const consulta = useConsulta<MargenDeLaCarta>('margenDeCarta', {
    local_id: local,
    lista_precio_id: lista,
  });
  return (
    <SegunCarta consulta={consulta} icono={Percent} espera="El margen de tus platos aparecerá aquí">
      {(datos) =>
        datos.platos.length === 0 && datos.listas.length < 2 ? (
          <Vacio icono={Percent} titulo="Todavía no hay platos con precio" />
        ) : (
          <TablaCompleta<PlatoConMargen>
            nombre="margen de los platos"
            consulta={consulta}
            exportar={{
              reporte: 'margen_carta',
              parametros: { local_id: local, lista_precio_id: lista },
            }}
            filasDe={datos.platos}
            icono={Percent}
            vacia="Esta lista no tiene platos con precio"
            claveDe={({ producto_id }) => String(producto_id)}
            {...(capacidades.has('catalogo.editar')
              ? {
                  destinoDe: ({ producto_id }: PlatoConMargen) =>
                    `/carta/platos/${String(producto_id)}`,
                }
              : {})}
            filtros={[
              {
                id: 'categoria',
                nombre: 'Categoría',
                opciones: categoriasDe(datos.platos).map((nombre) => ({ valor: nombre, nombre })),
                cumple: ({ categoria }, valor) => categoria === valor,
              },
              {
                id: 'costeo',
                nombre: 'Costeo',
                opciones: ESTADOS,
                cumple: (plato, valor) => estadoDe(plato) === valor,
              },
            ]}
            columnas={[
              { id: 'nombre', titulo: 'Plato', valor: ({ nombre }) => nombre },
              {
                id: 'precio',
                titulo: 'Precio',
                numerica: true,
                valor: ({ precio_cent }) => precio_cent,
                celda: ({ precio_cent }) => soles(precio_cent),
              },
              {
                id: 'venta',
                titulo: 'Sin impuestos',
                numerica: true,
                valor: ({ valor_venta_cent }) => valor_venta_cent,
                celda: ({ valor_venta_cent }) => soles(valor_venta_cent),
              },
              {
                id: 'costo',
                titulo: 'Costo',
                numerica: true,
                valor: ({ costo_cent }) => costo_cent,
                celda: (plato) =>
                  plato.costo_cent === null ? loQueFalta(plato) : soles(plato.costo_cent),
              },
              {
                id: 'deja',
                titulo: 'Deja',
                numerica: true,
                valor: ({ contribucion_cent }) => contribucion_cent,
                celda: ({ contribucion_cent }) =>
                  contribucion_cent === null ? null : soles(contribucion_cent),
              },
              {
                id: 'margen',
                titulo: 'Margen',
                numerica: true,
                valor: ({ margen_bp }) => margen_bp,
                celda: ({ margen_bp }) => (margen_bp === null ? null : porcentaje(margen_bp)),
              },
            ]}
            accionPrincipal={
              datos.listas.length > 1 && (
                <ListaDesplegable
                  nombre="Lista de precios"
                  valor={String(datos.lista_precio_id)}
                  opciones={datos.listas.map(({ id, nombre }) => ({ valor: String(id), nombre }))}
                  alElegir={setLista}
                />
              )
            }
          />
        )
      }
    </SegunCarta>
  );
}

export function MargenPorPlato() {
  const { local } = useFiltros();
  return local === null ? (
    <ElegirLocal para="ver el margen de sus platos" />
  ) : (
    <Platos key={local} local={local} />
  );
}
