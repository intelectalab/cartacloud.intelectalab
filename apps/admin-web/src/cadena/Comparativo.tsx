import { Store } from 'lucide-react';
import type { Consulta } from '../api/contexto';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { useFiltros } from '../estructura/filtros';
import type { LocalComparado, ReporteDeRed } from '../paginas/reportes';
import { porcentaje, soles } from '../util/formato';
import type { ReporteDeFranquicias } from './tipos';

type Medida =
  | 'cuentas'
  | 'venta_neta_cent'
  | 'ticket_promedio_cent'
  | 'costo_insumos_bp'
  | 'costo_laboral_bp'
  | 'auditoria_bp'
  | 'por_facturar_cent';

type Fila = Record<Medida, number | null> & {
  clave: string;
  nombre: string;
  tipo: 'propio' | 'franquicia';
  destino: string;
};

const TIPOS = { propio: 'Propio', franquicia: 'Franquicia' } as const;

const deLocal = (local: LocalComparado): Fila => ({
  ...local,
  clave: `local-${String(local.local_id)}`,
  tipo: 'propio',
  destino: `/ventas?local=${String(local.local_id)}`,
  por_facturar_cent: null,
});

const deFranquicia = (una: ReporteDeFranquicias['datos'][number]): Fila => ({
  clave: `franquicia-${String(una.franquicia_id)}`,
  nombre: una.nombre,
  tipo: 'franquicia',
  destino: `/red/franquicias/${String(una.franquicia_id)}`,
  venta_neta_cent: una.venta_neta_cent,
  cuentas: una.cuentas,
  ticket_promedio_cent: una.ticket_cent,
  costo_insumos_bp: null,
  costo_laboral_bp: null,
  auditoria_bp: null,
  por_facturar_cent: una.total_cent,
});

const columna = (id: Medida, titulo: string, formato: (valor: number) => string) => ({
  id,
  titulo,
  numerica: true,
  valor: (fila: Fila) => fila[id],
  celda: (fila: Fila) => {
    const valor = fila[id];
    return valor === null ? '–' : formato(valor);
  },
});

export function Comparativo({
  consulta,
  franquicias,
}: {
  consulta: Consulta<ReporteDeRed>;
  franquicias: Consulta<ReporteDeFranquicias | null>;
}) {
  const { desde, hasta } = useFiltros();
  const datos = consulta.tipo === 'lista' ? consulta.datos : null;
  const unidas = franquicias.tipo === 'lista' ? franquicias.datos : null;
  return (
    <TablaCompleta<Fila>
      nombre="locales comparados"
      consulta={consulta}
      exportar={{ reporte: 'red', parametros: { desde, hasta } }}
      filasDe={[
        ...(datos?.locales ?? []).map(deLocal),
        ...(datos === null ? [] : (unidas?.datos ?? []).map(deFranquicia)),
      ]}
      icono={Store}
      vacia="La comparación de tus locales aparecerá aquí"
      claveDe={({ clave }) => clave}
      destinoDe={({ destino }) => destino}
      filtros={[
        {
          id: 'tipo',
          nombre: 'Tipo',
          opciones: Object.entries(TIPOS).map(([valor, nombre]) => ({ valor, nombre })),
          cumple: ({ tipo }, valor) => tipo === valor,
        },
      ]}
      columnas={[
        { id: 'nombre', titulo: 'Local', valor: ({ nombre }) => nombre },
        { id: 'tipo', titulo: 'Tipo', valor: ({ tipo }) => TIPOS[tipo] },
        columna('venta_neta_cent', 'Venta neta', soles),
        columna('cuentas', 'Cuentas', String),
        columna('ticket_promedio_cent', 'Ticket', soles),
        ...(datos?.ve_costos === false
          ? []
          : [
              columna('costo_insumos_bp', 'Insumos', porcentaje),
              columna('costo_laboral_bp', 'Personal', porcentaje),
            ]),
        columna('auditoria_bp', 'Auditoría', porcentaje),
        ...(unidas === null ? [] : [columna('por_facturar_cent', 'A facturar', soles)]),
      ]}
    />
  );
}
