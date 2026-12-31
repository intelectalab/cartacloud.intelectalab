import {
  CalendarCheck,
  CalendarHeart,
  ChartPie,
  FolderOpen,
  Handshake,
  Percent,
  TriangleAlert,
} from 'lucide-react';
import { Link } from 'react-router';
import { useConsulta, type Consulta } from '../api/contexto';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { Pestanas } from '../componentes/Pestanas';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import type { Columna, Filtro } from '../componentes/tabla/Tabla';
import { Cifras } from '../componentes/Tarjeta';
import { useConFiltros, useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { Contador } from '../graficos/Contador';
import { ListaDeRecurso } from '../recursos/ListaDeRecurso';
import { ESTADOS_DE_COTIZACION, type Fila } from '../recursos/recursos';
import { useNombres } from '../recursos/useTodo';
import { fechaCorta, porcentaje, soles } from '../util/formato';

interface ResumenDeEventos {
  cartera_cent: number;
  confirmado_cent: number;
  tasa_cierre_bp: number | null;
  margen_real_bp: number | null;
  por_tipo: {
    tipo: string;
    eventos: number;
    personas: number;
    total_cent: number;
    margen_real_bp: number | null;
  }[];
  sobre_costo: {
    id: number;
    cliente_nombre: string;
    fecha_evento: string;
    proyectado_cent: number;
    real_cent: number;
    exceso_bp: number | null;
  }[];
}

type PorTipoDeEvento = ResumenDeEventos['por_tipo'][number];

const VER_COSTOS = 'receta.ver_costo';

const enMargen = (valor: unknown): string =>
  typeof valor === 'number' ? porcentaje(valor) : 'Sin dato';

const MARGENES: readonly Columna<Fila>[] = [
  {
    id: 'margen_cotizado_bp',
    titulo: 'Margen cotizado',
    numerica: true,
    valor: (fila) => enMargen(fila['margen_cotizado_bp']),
  },
  {
    id: 'margen_real_bp',
    titulo: 'Margen real',
    numerica: true,
    valor: (fila) => enMargen(fila['margen_real_bp']),
  },
];

const ESTADO = { id: 'estado', nombre: 'Estado', opciones: ESTADOS_DE_COTIZACION };

const cifra = (valor: number | null | undefined, formato: (valor: number) => string) =>
  valor == null ? {} : { valor: <Contador valor={valor} formato={formato} /> };

function PorTipo({ consulta }: { consulta: Consulta<ResumenDeEventos> }) {
  const { capacidades } = useSesion();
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
          <TablaCompleta<PorTipoDeEvento>
            nombre="tipos de evento"
            consulta={consulta}
            filasDe={tipos}
            vacia={vacio.titulo}
            claveDe={({ tipo }) => tipo}
            destinoDe={({ tipo }) =>
              `/eventos?ver=cotizaciones&tipo_evento=${encodeURIComponent(tipo)}`
            }
            columnas={[
              { id: 'tipo', titulo: 'Tipo de evento', valor: ({ tipo }) => tipo },
              { id: 'eventos', titulo: 'Eventos', numerica: true, valor: ({ eventos }) => eventos },
              {
                id: 'personas',
                titulo: 'Personas',
                numerica: true,
                valor: ({ personas }) => personas,
              },
              {
                id: 'total',
                titulo: 'Venta',
                numerica: true,
                valor: ({ total_cent }) => total_cent,
                celda: ({ total_cent }) => soles(total_cent),
              },
              ...(capacidades.has(VER_COSTOS)
                ? [
                    {
                      id: 'margen',
                      titulo: 'Margen real',
                      numerica: true,
                      valor: ({ margen_real_bp }: PorTipoDeEvento) => margen_real_bp,
                      celda: ({ margen_real_bp }: PorTipoDeEvento) => enMargen(margen_real_bp),
                    },
                  ]
                : []),
            ]}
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
          {
            id: 'cotizaciones',
            nombre: 'Cotizaciones',
            contenido: (
              <>
                <SobreCosto eventos={datos?.sobre_costo ?? []} />
                <Cotizaciones tipos={datos?.por_tipo.map(({ tipo }) => tipo)} />
              </>
            ),
          },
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

function SobreCosto({ eventos }: { eventos: ResumenDeEventos['sobre_costo'] }) {
  const conFiltros = useConFiltros();
  if (eventos.length === 0) return null;
  return (
    <ul className="avisos-vigentes" aria-label="Eventos que costaron más de lo cotizado">
      {eventos.map(
        ({ id, cliente_nombre, fecha_evento, proyectado_cent, real_cent, exceso_bp }) => (
          <li key={id}>
            <span className="aviso-icono">
              <TriangleAlert size={19} aria-hidden />
            </span>
            <div>
              <Link to={conFiltros(`/eventos/cotizaciones/${String(id)}`)}>
                {`${cliente_nombre} costó ${exceso_bp === null ? 'más' : `${porcentaje(exceso_bp)} más`} de lo cotizado`}
              </Link>
              <p>
                {`Evento del ${fechaCorta(fecha_evento).slice(0, 10)}. Calculaste ${soles(proyectado_cent)} y gastaste ${soles(real_cent)}.`}
              </p>
            </div>
          </li>
        ),
      )}
    </ul>
  );
}

function Cotizaciones({ tipos = [] }: { tipos?: readonly string[] | undefined }) {
  const { capacidades } = useSesion();
  const { local } = useFiltros();
  const ambientes = useNombres('ambientes', { local_id: local });
  const como = (id: string, nombre: string, opciones: Filtro['opciones']) =>
    opciones.length === 0 ? [] : [{ id, nombre, opciones }];
  return (
    <ListaDeRecurso
      recurso="cotizaciones"
      icono={CalendarHeart}
      filtros={[
        ESTADO,
        ...como(
          'tipo_evento',
          'Tipo de evento',
          tipos.map((tipo) => ({ valor: tipo, nombre: tipo })),
        ),
        ...como(
          'ambiente_id',
          'Ambiente',
          [...ambientes].map(([valor, nombre]) => ({ valor, nombre })),
        ),
      ]}
      otrasColumnas={capacidades.has(VER_COSTOS) ? MARGENES : []}
    />
  );
}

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
