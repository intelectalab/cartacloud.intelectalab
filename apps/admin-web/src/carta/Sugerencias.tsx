import { ChartColumnIncreasing, Lightbulb, Link2, Store } from 'lucide-react';
import { useConsulta } from '../api/contexto';
import { useParteDe } from '../api/parte';
import { Vacio } from '../componentes/Estados';
import { Pestanas } from '../componentes/Pestanas';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { ListaDeRecurso } from '../recursos/ListaDeRecurso';
import { fechaCorta, porcentaje, soles } from '../util/formato';

interface Juntos {
  producto_id: number;
  plato: string;
  sugerir_producto_id: number;
  sugerido: string;
  puntaje_bp: number;
  juntos: number;
}

interface DelHistorial {
  calculado_en: string | null;
  dias: number;
  ventas_como_minimo: number;
  datos: Juntos[];
}

interface Resultado {
  producto_id: number;
  plato: string;
  sugerir_producto_id: number;
  sugerido: string;
  fuente: 'regla' | 'historial';
  mostradas: number;
  aceptadas: number;
  aceptacion_bp: number;
  venta_neta_cent: number;
}

function SePidenJuntos({ local }: { local: string }) {
  const consulta = useParteDe<DelHistorial>('locales', local, 'sugerencias');
  const datos = consulta.tipo === 'lista' ? consulta.datos : null;
  return (
    <>
      <TablaCompleta<Juntos>
        nombre="platos que se piden juntos"
        consulta={consulta}
        filasDe={datos?.datos ?? []}
        icono={Link2}
        vacia="Todavía no hay ventas suficientes para comparar"
        claveDe={({ producto_id, sugerir_producto_id }) =>
          `${String(producto_id)}-${String(sugerir_producto_id)}`
        }
        destinoDe={({ sugerir_producto_id }) => `/carta/platos/${String(sugerir_producto_id)}`}
        columnas={[
          { id: 'plato', titulo: 'Cuando piden', valor: ({ plato }) => plato },
          { id: 'sugerido', titulo: 'Se ofrece', valor: ({ sugerido }) => sugerido },
          {
            id: 'veces',
            titulo: 'Lo piden también',
            numerica: true,
            valor: ({ puntaje_bp }) => puntaje_bp,
            celda: ({ puntaje_bp }) => porcentaje(puntaje_bp),
          },
          { id: 'ventas', titulo: 'Ventas', numerica: true, valor: ({ juntos }) => juntos },
        ]}
      />
      {datos !== null && (
        <p className="nota">
          Se calcula cada noche con los últimos {datos.dias} días.
          {datos.calculado_en !== null && ` Última vez: ${fechaCorta(datos.calculado_en)}.`}
        </p>
      )}
    </>
  );
}

function DelLocal() {
  const { local } = useFiltros();
  return local === null ? (
    <Vacio icono={Store} titulo="Elige un local en la barra de arriba" />
  ) : (
    <SePidenJuntos key={local} local={local} />
  );
}

function Resultados() {
  const { local, desde, hasta } = useFiltros();
  const consulta = useConsulta<{ datos: Resultado[] }>('resultadoDeSugerencias', {
    local_id: local,
    desde,
    hasta,
  });
  return (
    <TablaCompleta<Resultado>
      nombre="resultados de sugerencias"
      consulta={consulta}
      filasDe={consulta.tipo === 'lista' ? consulta.datos.datos : []}
      icono={ChartColumnIncreasing}
      vacia="No se mostraron sugerencias en estas fechas"
      claveDe={({ producto_id, sugerir_producto_id, fuente }) =>
        `${String(producto_id)}-${String(sugerir_producto_id)}-${fuente}`
      }
      destinoDe={({ sugerir_producto_id }) => `/carta/platos/${String(sugerir_producto_id)}`}
      columnas={[
        { id: 'plato', titulo: 'Cuando piden', valor: ({ plato }) => plato },
        { id: 'sugerido', titulo: 'Se ofreció', valor: ({ sugerido }) => sugerido },
        {
          id: 'fuente',
          titulo: 'Origen',
          valor: ({ fuente }) => (fuente === 'regla' ? 'Tuya' : 'Por tus ventas'),
        },
        {
          id: 'mostradas',
          titulo: 'Se mostró',
          numerica: true,
          valor: ({ mostradas }) => mostradas,
        },
        {
          id: 'aceptadas',
          titulo: 'Aceptaron',
          numerica: true,
          valor: ({ aceptadas }) => aceptadas,
        },
        {
          id: 'tasa',
          titulo: 'Aceptación',
          numerica: true,
          valor: ({ aceptacion_bp }) => aceptacion_bp,
          celda: ({ aceptacion_bp }) => porcentaje(aceptacion_bp),
        },
        {
          id: 'venta',
          titulo: 'Vendiste, sin IGV',
          numerica: true,
          valor: ({ venta_neta_cent }) => venta_neta_cent,
          celda: ({ venta_neta_cent }) => soles(venta_neta_cent),
        },
      ]}
    />
  );
}

export function Sugerencias() {
  const { capacidades } = useSesion();
  return (
    <Pestanas
      nombre="Sugerencias"
      pestanas={[
        {
          id: 'propias',
          nombre: 'Tuyas',
          contenido: <ListaDeRecurso recurso="sugerencias" icono={Lightbulb} />,
        },
        { id: 'juntos', nombre: 'Se piden juntos', contenido: <DelLocal /> },
        ...(capacidades.has('reporte.financiero')
          ? [{ id: 'resultados', nombre: 'Resultados', contenido: <Resultados /> }]
          : []),
      ]}
    />
  );
}
