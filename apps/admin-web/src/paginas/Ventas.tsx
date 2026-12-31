import {
  CalendarDays,
  HandCoins,
  HandHeart,
  Layers,
  ListPlus,
  Ticket,
  Users,
  Utensils,
} from 'lucide-react';
import { useConsulta, type Consulta } from '../api/contexto';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { Pestanas } from '../componentes/Pestanas';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { Cifras } from '../componentes/Tarjeta';
import { useFiltros } from '../estructura/filtros';
import { Anillo } from '../graficos/Anillo';
import { Cambio } from '../graficos/Cambio';
import { Contador } from '../graficos/Contador';
import { Serie } from '../graficos/Serie';
import { VentaPorHora } from '../graficos/VentaPorHora';
import { fechaCorta, numero, porcentaje, soles } from '../util/formato';
import { contar } from './contar';
import {
  cambioEnPuntosBasicos,
  enCuentas,
  type PlatoVendido,
  type ReporteDeVentas,
  type VentaPorPersona,
} from './reportes';

const SIN_VENTAS = 'Todavía no hay ventas en este periodo';
const COMPLETA = 'Esta fila ya muestra todo su detalle';

function DiasYHoras({ consulta }: { consulta: Consulta<ReporteDeVentas> }) {
  return (
    <SegunConsulta
      consulta={consulta}
      icono={CalendarDays}
      espera="Tu venta de cada día aparecerá aquí"
    >
      {({ por_dia, por_hora }) =>
        por_dia.length === 0 ? (
          <Vacio icono={CalendarDays} titulo={SIN_VENTAS} />
        ) : (
          <div className="graficos-apilados">
            {por_dia.length > 1 && (
              <section>
                <h3>Por día</h3>
                <Serie
                  nombre="Venta por día"
                  forma={por_dia.length > 2 ? 'linea' : 'columnas'}
                  puntos={por_dia.map(({ dia, venta_neta_cent, cuentas }) => ({
                    nombre: fechaCorta(dia),
                    etiqueta: fechaCorta(dia).slice(0, 5),
                    valor: venta_neta_cent,
                    texto: soles(venta_neta_cent),
                    detalle: enCuentas(cuentas),
                  }))}
                />
              </section>
            )}
            <section>
              <h3>Por hora</h3>
              <VentaPorHora horas={por_hora} />
            </section>
          </div>
        )
      }
    </SegunConsulta>
  );
}

function PorPlato({ consulta }: { consulta: Consulta<ReporteDeVentas> }) {
  const datos = consulta.tipo === 'lista' ? consulta.datos : null;
  const total = datos?.venta_neta_cent ?? 0;
  const parte = ({ venta_neta_cent }: PlatoVendido) =>
    total > 0 ? Math.round((venta_neta_cent / total) * 1000) * 10 : null;
  return (
    <TablaCompleta<PlatoVendido>
      nombre="ventas por plato"
      consulta={consulta}
      filasDe={datos?.por_plato ?? []}
      icono={Utensils}
      vacia={SIN_VENTAS}
      claveDe={({ producto_id, nombre }) => (producto_id === null ? nombre : String(producto_id))}
      sinDetalle={COMPLETA}
      columnas={[
        { id: 'nombre', titulo: 'Plato', valor: ({ nombre }) => nombre },
        {
          id: 'unidades',
          titulo: 'Unidades',
          numerica: true,
          valor: ({ unidades_mil }) => unidades_mil,
          celda: ({ unidades_mil }) => numero(unidades_mil),
        },
        {
          id: 'venta',
          titulo: 'Venta neta',
          numerica: true,
          valor: ({ venta_neta_cent }) => venta_neta_cent,
          celda: ({ venta_neta_cent }) => soles(venta_neta_cent),
        },
        {
          id: 'parte',
          titulo: 'Parte de la venta',
          numerica: true,
          valor: parte,
          celda: (plato) => {
            const suya = parte(plato);
            return suya === null ? '–' : porcentaje(suya);
          },
        },
      ]}
    />
  );
}

function PorPersona({ consulta }: { consulta: Consulta<ReporteDeVentas> }) {
  return (
    <TablaCompleta<VentaPorPersona>
      nombre="ventas por persona"
      consulta={consulta}
      filasDe={consulta.tipo === 'lista' ? consulta.datos.por_persona : []}
      icono={Users}
      vacia={SIN_VENTAS}
      claveDe={({ usuario_id }) => String(usuario_id)}
      sinDetalle={COMPLETA}
      columnas={[
        { id: 'nombre', titulo: 'Persona', valor: ({ nombre }) => nombre },
        {
          id: 'cuentas',
          titulo: 'Cuentas',
          numerica: true,
          valor: ({ cuentas }) => cuentas,
        },
        {
          id: 'ticket',
          titulo: 'Ticket promedio',
          numerica: true,
          valor: ({ ticket_promedio_cent }) => ticket_promedio_cent,
          celda: ({ ticket_promedio_cent }) =>
            ticket_promedio_cent === null ? '–' : soles(ticket_promedio_cent),
        },
        {
          id: 'venta',
          titulo: 'Venta neta',
          numerica: true,
          valor: ({ venta_neta_cent }) => venta_neta_cent,
          celda: ({ venta_neta_cent }) => soles(venta_neta_cent),
        },
      ]}
    />
  );
}

export function Ventas() {
  const { local, desde, hasta } = useFiltros();
  const consulta = useConsulta<ReporteDeVentas>('ventas', { local_id: local, desde, hasta });
  const datos = consulta.tipo === 'lista' ? consulta.datos : null;
  const anterior = datos?.anterior ?? null;
  const cambio =
    datos && anterior && cambioEnPuntosBasicos(anterior.venta_neta_cent, datos.venta_neta_cent);
  return (
    <>
      <Cifras
        cifras={[
          {
            nombre: 'Venta del periodo',
            explica:
              anterior === null
                ? 'Venta neta entre las fechas elegidas. No hay ventas en el periodo anterior para comparar.'
                : `Venta neta entre las fechas elegidas. Del ${fechaCorta(anterior.desde)} al ${fechaCorta(anterior.hasta)} fue ${soles(anterior.venta_neta_cent)}.`,
            destino: '/ventas?ver=dias',
            icono: HandCoins,
            valor: datos && (
              <span className="cifra-con-cambio">
                <Contador valor={datos.venta_neta_cent} formato={soles} />
                {cambio !== null && (
                  <Cambio puntosBasicos={cambio} frente="frente al periodo anterior" />
                )}
              </span>
            ),
          },
          {
            nombre: 'Ticket promedio',
            explica: 'Venta neta dividida entre las cuentas cobradas.',
            destino: '/ventas?ver=personas',
            icono: Ticket,
            valor: contar(datos?.ticket_promedio_cent, soles),
          },
          {
            nombre: 'Ítems por cuenta',
            explica: 'Cuántos productos lleva cada cuenta en promedio.',
            destino: '/ventas?ver=platos',
            icono: ListPlus,
            valor: contar(datos?.items_por_cuenta_mil, numero),
          },
          {
            nombre: 'Recargo al consumo',
            explica: 'No es venta: se cobra aparte y se reparte entre el personal del local.',
            destino: '/personal?ver=equipo',
            icono: HandHeart,
            valor: contar(datos?.recargo_cent, soles),
          },
        ]}
      />
      <Pestanas
        nombre="Detalle de ventas"
        pestanas={[
          { id: 'dias', nombre: 'Días y horas', contenido: <DiasYHoras consulta={consulta} /> },
          { id: 'platos', nombre: 'Platos', contenido: <PorPlato consulta={consulta} /> },
          {
            id: 'canales',
            nombre: 'Canales',
            contenido: (
              <SegunConsulta
                consulta={consulta}
                icono={Layers}
                espera="Tu venta por canal aparecerá aquí"
              >
                {({ por_canal }) =>
                  por_canal.some(({ venta_neta_cent }) => venta_neta_cent > 0) ? (
                    <Anillo
                      nombre="Venta por canal"
                      centro="Venta neta"
                      formato={soles}
                      partes={por_canal.map(({ nombre, venta_neta_cent }) => ({
                        nombre,
                        valor: venta_neta_cent,
                      }))}
                    />
                  ) : (
                    <Vacio
                      icono={Layers}
                      titulo={SIN_VENTAS}
                      explica="Salón, para llevar, delivery propio, aplicaciones de delivery y kiosco."
                    />
                  )
                }
              </SegunConsulta>
            ),
          },
          { id: 'personas', nombre: 'Personas', contenido: <PorPersona consulta={consulta} /> },
        ]}
      />
    </>
  );
}
