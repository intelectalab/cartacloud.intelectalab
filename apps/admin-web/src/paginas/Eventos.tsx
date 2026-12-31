import {
  CalendarCheck,
  CalendarHeart,
  ChartPie,
  FolderOpen,
  Handshake,
  Percent,
} from 'lucide-react';
import { useConsulta, type Consulta } from '../api/contexto';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { Pestanas } from '../componentes/Pestanas';
import { Cifras } from '../componentes/Tarjeta';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { Barras } from '../graficos/Barras';
import { Contador } from '../graficos/Contador';
import { ListaDeRecurso } from '../recursos/ListaDeRecurso';
import { ESTADOS_DE_COTIZACION } from '../recursos/recursos';
import { porcentaje, soles } from '../util/formato';

interface ResumenDeEventos {
  cartera_cent: number;
  confirmado_cent: number;
  tasa_cierre_bp: number | null;
  margen_real_bp: number | null;
  por_tipo: { tipo: string; eventos: number; personas: number; total_cent: number }[];
}

const ESTADO = { id: 'estado', nombre: 'Estado', opciones: ESTADOS_DE_COTIZACION };

const cifra = (valor: number | null | undefined, formato: (valor: number) => string) =>
  valor == null ? {} : { valor: <Contador valor={valor} formato={formato} /> };

function PorTipo({ consulta }: { consulta: Consulta<ResumenDeEventos> }) {
  const vacio = {
    icono: ChartPie,
    titulo: 'Tus tipos de evento aparecerán aquí',
    explica: 'Cuánto vendes en cada uno: bodas, almuerzos de empresa, quinceañeros y otros.',
  };
  return (
    <SegunConsulta
      consulta={consulta}
      icono={vacio.icono}
      espera={vacio.titulo}
      explica={vacio.explica}
    >
      {({ por_tipo: tipos }) =>
        tipos.length === 0 ? (
          <Vacio {...vacio} />
        ) : (
          <Barras
            nombre="Venta por tipo de evento"
            barras={tipos.map(({ tipo, eventos, personas, total_cent }) => ({
              nombre: tipo,
              valor: total_cent,
              texto: soles(total_cent),
              detalle: `${String(eventos)} ${eventos === 1 ? 'evento' : 'eventos'}, ${String(personas)} personas`,
            }))}
          />
        )
      }
    </SegunConsulta>
  );
}

function ConResumen() {
  const { local } = useFiltros();
  const consulta = useConsulta<ResumenDeEventos>('eventos', { local_id: local });
  const datos = consulta.tipo === 'lista' ? consulta.datos : undefined;
  return (
    <>
      <Cifras
        cifras={[
          {
            nombre: 'Por responder',
            explica: 'Suma de las cotizaciones enviadas que siguen vigentes.',
            destino: '/eventos?ver=cotizaciones&estado=enviada',
            icono: FolderOpen,
            ...cifra(datos?.cartera_cent, soles),
          },
          {
            nombre: 'Confirmado',
            explica: 'Suma de los eventos confirmados que todavía no cierras.',
            destino: '/eventos?ver=cotizaciones&estado=confirmada',
            icono: CalendarCheck,
            ...cifra(datos?.confirmado_cent, soles),
          },
          {
            nombre: 'Tasa de cierre',
            explica: 'De cada 100 cotizaciones con respuesta o vencidas, cuántas se confirmaron.',
            destino: '/eventos?ver=cotizaciones',
            icono: Handshake,
            ...cifra(datos?.tasa_cierre_bp, porcentaje),
          },
          {
            nombre: 'Margen real',
            explica: 'Lo que quedó en los eventos cerrados, después de pagar su costo.',
            destino: '/eventos?ver=cotizaciones&estado=cerrada',
            icono: Percent,
            ...cifra(datos?.margen_real_bp, porcentaje),
          },
        ]}
      />
      <Pestanas
        nombre="Eventos"
        pestanas={[
          { id: 'cotizaciones', nombre: 'Cotizaciones', contenido: <Cotizaciones /> },
          {
            id: 'tipos',
            nombre: 'Por tipo de evento',
            contenido: <PorTipo consulta={consulta} />,
          },
        ]}
      />
    </>
  );
}

const Cotizaciones = () => (
  <ListaDeRecurso recurso="cotizaciones" icono={CalendarHeart} filtros={[ESTADO]} />
);

export function Eventos() {
  const { capacidades } = useSesion();
  if (capacidades.has('reporte.financiero')) return <ConResumen />;
  return (
    <section className="tarjeta">
      <div className="tarjeta-cuerpo">
        <Cotizaciones />
      </div>
    </section>
  );
}
