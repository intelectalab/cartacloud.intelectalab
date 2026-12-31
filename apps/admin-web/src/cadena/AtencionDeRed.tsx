import {
  CircleCheck,
  EyeOff,
  FileSpreadsheet,
  ListChecks,
  PackageOpen,
  Scale,
  TriangleAlert,
  type LucideIcon,
} from 'lucide-react';
import { Link } from 'react-router';
import type { Consulta } from '../api/contexto';
import { Cargando, Vacio } from '../componentes/Estados';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { useConsultaSi } from '../insumos/consultas';
import type { ReporteDeRed } from '../paginas/reportes';
import { porcentaje } from '../util/formato';
import { nombreDelMes } from '../util/fechas';
import type { Cumplimiento, ReporteDeFranquicias, ResumenDeCentral } from './tipos';

interface Punto {
  icono: LucideIcon;
  titulo: string;
  detalle: string;
  destino: string;
}

const datosDe = <T,>(consulta: Consulta<T | null>): T | null =>
  consulta.tipo === 'lista' ? consulta.datos : null;

const cuantos = (cantidad: number, uno: string, varios: string) =>
  `${String(cantidad)} ${cantidad === 1 ? uno : varios}`;

const deLocales = (red: ReporteDeRed | null): Punto[] =>
  (red?.locales ?? []).flatMap(({ local_id, nombre, costo_insumos_bp, meta_insumos_bp }) =>
    costo_insumos_bp === null || meta_insumos_bp === null || costo_insumos_bp <= meta_insumos_bp
      ? []
      : [
          {
            icono: Scale,
            titulo: `${nombre} pasó su meta de insumos`,
            detalle: `Gastó ${porcentaje(costo_insumos_bp)} de su venta. Su meta es ${porcentaje(meta_insumos_bp)}.`,
            destino: `/insumos?local=${String(local_id)}`,
          },
        ],
  );

const deFranquicias = (reporte: ReporteDeFranquicias | null): Punto[] =>
  (reporte?.datos ?? []).flatMap(
    ({ franquicia_id, nombre, comparte_reportes, mes_por_preparar }) => {
      const destino = `/red/franquicias/${String(franquicia_id)}`;
      if (!comparte_reportes) {
        return [
          {
            icono: EyeOff,
            titulo: `${nombre} no comparte sus ventas`,
            detalle: 'Sin sus totales no se puede calcular su regalía.',
            destino,
          },
        ];
      }
      return mes_por_preparar === null
        ? []
        : [
            {
              icono: FileSpreadsheet,
              titulo: `Falta preparar la regalía de ${nombre}`,
              detalle: `Corresponde a ${nombreDelMes(mes_por_preparar)}.`,
              destino,
            },
          ];
    },
  );

function deCentral(resumen: ResumenDeCentral | null): Punto[] {
  if (resumen === null) return [];
  const [peor] = resumen.productos
    .filter(({ merma_bp }) => (merma_bp ?? 0) > 0)
    .sort((a, b) => (b.merma_bp ?? 0) - (a.merma_bp ?? 0));
  return [
    ...(resumen.por_atender === 0
      ? []
      : [
          {
            icono: PackageOpen,
            titulo: cuantos(resumen.por_atender, 'pedido por despachar', 'pedidos por despachar'),
            detalle: 'La cocina central todavía no los envía.',
            destino: '/red?ver=central&de=pedidos&estado=pedido',
          },
        ]),
    ...(resumen.pedidos_con_diferencia === 0
      ? []
      : [
          {
            icono: TriangleAlert,
            titulo: cuantos(
              resumen.pedidos_con_diferencia,
              'pedido llegó con diferencias',
              'pedidos llegaron con diferencias',
            ),
            detalle: 'Mira qué faltó y qué explicó el local.',
            destino: '/red?ver=central&de=pedidos&estado=con_diferencia',
          },
        ]),
    ...(peor === undefined
      ? []
      : [
          {
            icono: Scale,
            titulo: `${peor.insumo} tuvo la mayor merma`,
            detalle: `Se perdió ${porcentaje(peor.merma_bp ?? 0)} al producirla en estas fechas.`,
            destino: '/red?ver=central&de=rendimiento',
          },
        ]),
  ];
}

const deListas = (reporte: Cumplimiento | null): Punto[] =>
  reporte === null || reporte.faltantes_en_total === 0
    ? []
    : [
        {
          icono: ListChecks,
          titulo: cuantos(reporte.faltantes_en_total, 'lista sin firmar', 'listas sin firmar'),
          detalle: 'Aperturas y cierres que faltan en estas fechas.',
          destino: '/personal?ver=listas&de=cumplimiento',
        },
      ];

export function AtencionDeRed({
  red,
  franquicias,
}: {
  red: Consulta<ReporteDeRed>;
  franquicias: Consulta<ReporteDeFranquicias | null>;
}) {
  const { desde, hasta } = useFiltros();
  const { capacidadesDeEmpresa: puede } = useSesion();
  const periodo = { desde, hasta };
  const central = useConsultaSi<ResumenDeCentral>(
    puede.has('cocina_central.gestionar'),
    'resumenDeCentral',
    periodo,
  );
  const listas = useConsultaSi<Cumplimiento>(
    puede.has('turno.cerrar') || puede.has('reporte.operativo'),
    'cumplimientoDeListas',
    periodo,
  );
  if ([red, franquicias, central, listas].some(({ tipo }) => tipo === 'cargando')) {
    return <Cargando />;
  }
  const puntos = [
    ...deLocales(datosDe(red)),
    ...deFranquicias(datosDe(franquicias)),
    ...deCentral(datosDe(central)),
    ...deListas(datosDe(listas)),
  ];
  if ([red, franquicias, central, listas].some(({ tipo }) => tipo === 'error')) {
    puntos.push({
      icono: TriangleAlert,
      titulo: 'No se pudo revisar toda la red',
      detalle: 'Puede faltar algún aviso. Vuelve a abrir esta pantalla.',
      destino: '/red',
    });
  }
  if (puntos.length === 0) return <Vacio icono={CircleCheck} titulo="Nada pendiente por ahora" />;
  return (
    <ul className="avisos-vigentes">
      {puntos.map(({ icono: Icono, titulo, detalle, destino }) => (
        <li key={titulo}>
          <span className="aviso-icono">
            <Icono size={19} aria-hidden />
          </span>
          <div>
            <Link to={destino}>{titulo}</Link>
            <p>{detalle}</p>
          </div>
        </li>
      ))}
    </ul>
  );
}
