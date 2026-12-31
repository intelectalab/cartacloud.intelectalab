import {
  CircleCheck,
  ClockAlert,
  FileWarning,
  ListTodo,
  PackageMinus,
  PackageX,
  Percent,
  TrendingDown,
  TriangleAlert,
  Users,
  type LucideIcon,
} from 'lucide-react';
import { Link } from 'react-router';
import type { Consulta } from '../api/contexto';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { clases } from '../util/clases';
import { fechaCorta, porcentaje } from '../util/formato';
import { PANTALLAS } from './pantallas';
import { puedeVer, useSesion } from './sesion';

type Tipo =
  | 'comprobante_rechazado'
  | 'venta_por_revisar'
  | 'caja_sin_cerrar'
  | 'stock_negativo'
  | 'stock_bajo'
  | 'incidencia_abierta';

type TipoDeGestion = 'costo_laboral_alto' | 'margen_bajo' | 'cambio_de_tasa';

interface AvisoContado {
  tipo: Tipo;
  local_id: number;
  local: string;
  cantidad: number;
  nombres: string[];
}

interface AvisoDeGestion {
  tipo: TipoDeGestion;
  local_id: number | null;
  local: string | null;
  cantidad: number;
  nombres: string[];
  datos: {
    valor_bp?: number;
    referencia_bp?: number;
    producto_id?: number;
    desde?: string;
    hasta?: string;
    fecha?: string;
    tasa_antes_bp?: number;
    tasa_despues_bp?: number;
    confirmada?: boolean;
  };
}

export type Aviso = AvisoContado | AvisoDeGestion;

export interface RespuestaDeAvisos {
  datos: Aviso[];
}

const PRESENTACION: Record<
  Tipo,
  { uno: string; varios: string; icono: LucideIcon; grave: boolean; pantalla: string; ver: string }
> = {
  comprobante_rechazado: {
    uno: 'comprobante rechazado por SUNAT',
    varios: 'comprobantes rechazados por SUNAT',
    icono: FileWarning,
    grave: true,
    pantalla: 'caja',
    ver: 'ver=comprobantes&estado=rechazado',
  },
  venta_por_revisar: {
    uno: 'caso por revisar',
    varios: 'casos por revisar',
    icono: ListTodo,
    grave: false,
    pantalla: 'revisiones',
    ver: 'estado=pendiente',
  },
  caja_sin_cerrar: {
    uno: 'caja sin cerrar de un día anterior',
    varios: 'cajas sin cerrar de un día anterior',
    icono: ClockAlert,
    grave: true,
    pantalla: 'caja',
    ver: 'ver=cajas',
  },
  stock_negativo: {
    uno: 'insumo con stock negativo',
    varios: 'insumos con stock negativo',
    icono: PackageX,
    grave: true,
    pantalla: 'insumos',
    ver: 'ver=stock',
  },
  stock_bajo: {
    uno: 'insumo por debajo de su mínimo',
    varios: 'insumos por debajo de su mínimo',
    icono: PackageMinus,
    grave: false,
    pantalla: 'insumos',
    ver: 'ver=comprar',
  },
  incidencia_abierta: {
    uno: 'incidencia sin atender',
    varios: 'incidencias sin atender',
    icono: TriangleAlert,
    grave: false,
    pantalla: 'personal',
    ver: 'ver=listas&de=incidencias&estado=abierta',
  },
};

const rutaDe = (pantalla: string) => PANTALLAS.find(({ id }) => id === pantalla)?.ruta ?? '/';

const GESTION: Record<
  TipoDeGestion,
  {
    icono: LucideIcon;
    grave: boolean;
    pantalla: string;
    ruta: (aviso: AvisoDeGestion) => string;
    titulo: (aviso: AvisoDeGestion) => string;
    detalle: (datos: AvisoDeGestion['datos']) => string;
  }
> = {
  costo_laboral_alto: {
    icono: Users,
    grave: false,
    pantalla: 'personal',
    ruta: () => '/personal?ver=equipo',
    titulo: () => 'Costo laboral sobre la meta',
    detalle: ({ valor_bp = 0, referencia_bp = 0, desde = '', hasta = '' }) =>
      `${porcentaje(valor_bp)} de la venta contra ${porcentaje(referencia_bp)} de meta, del ${fechaCorta(desde)} al ${fechaCorta(hasta)}`,
  },
  margen_bajo: {
    icono: TrendingDown,
    grave: false,
    pantalla: 'carta',
    ruta: ({ datos }) => `/carta/platos/${String(datos.producto_id)}`,
    titulo: ({ nombres }) => `${nombres.join(', ')} es tu plato con menos margen`,
    detalle: ({ valor_bp = 0, referencia_bp = 0 }) =>
      `${porcentaje(valor_bp)} contra ${porcentaje(referencia_bp)} de promedio en tu carta`,
  },
  cambio_de_tasa: {
    icono: Percent,
    grave: false,
    pantalla: 'configuracion',
    ruta: () => '/configuracion/impuestos',
    titulo: ({ datos }) => `La tasa de IGV cambia el ${fechaCorta(datos.fecha ?? '')}`,
    detalle: ({ tasa_antes_bp = 0, tasa_despues_bp = 0, confirmada = false }) =>
      `Pasa de ${porcentaje(tasa_antes_bp)} a ${porcentaje(tasa_despues_bp)}. Tus precios no cambian solos.${confirmada ? '' : ' Confírmalo con tu contador.'}`,
  },
};

const esDeGestion = (aviso: Aviso): aviso is AvisoDeGestion => aviso.tipo in GESTION;

const enLista = ({ nombres, cantidad }: AvisoContado) =>
  cantidad > nombres.length
    ? `${nombres.join(', ')} y ${String(cantidad - nombres.length)} más`
    : nombres.join(', ');

function presentar(aviso: Aviso) {
  if (esDeGestion(aviso)) {
    const { ruta, titulo, detalle, ...comun } = GESTION[aviso.tipo];
    const destino = ruta(aviso);
    return {
      ...comun,
      titulo: titulo(aviso),
      detalle: detalle(aviso.datos),
      destino:
        aviso.local_id === null
          ? destino
          : `${destino}${destino.includes('?') ? '&' : '?'}local=${String(aviso.local_id)}`,
    };
  }
  const { uno, varios, ver, ...comun } = PRESENTACION[aviso.tipo];
  return {
    ...comun,
    titulo: `${String(aviso.cantidad)} ${aviso.cantidad === 1 ? uno : varios}`,
    detalle: enLista(aviso),
    destino: `${rutaDe(comun.pantalla)}?local=${String(aviso.local_id)}&${ver}`,
  };
}

export function AvisosVigentes({
  consulta,
  local = null,
  alAbrir,
}: {
  consulta: Consulta<RespuestaDeAvisos>;
  local?: string | null;
  alAbrir?: () => void;
}) {
  const sesion = useSesion();
  return (
    <SegunConsulta consulta={consulta} espera="Tus avisos llegarán aquí">
      {({ datos }) => {
        const visibles = datos.filter(
          ({ local_id }) => local === null || local_id === null || String(local_id) === local,
        );
        if (visibles.length === 0) {
          return <Vacio icono={CircleCheck} titulo="Nada pendiente por ahora" />;
        }
        return (
          <ul className="avisos-vigentes">
            {visibles.map((aviso) => {
              const { icono: Icono, grave, pantalla, titulo, destino, detalle } = presentar(aviso);
              return (
                <li key={`${aviso.tipo}-${String(aviso.local_id)}`}>
                  <span className={clases('aviso-icono', grave && 'aviso-grave')}>
                    <Icono size={19} aria-hidden />
                  </span>
                  <div>
                    {puedeVer(sesion, pantalla) ? (
                      <Link to={destino} onClick={alAbrir}>
                        {titulo}
                      </Link>
                    ) : (
                      <strong>{titulo}</strong>
                    )}
                    <p>
                      {local === null &&
                        aviso.local !== null &&
                        sesion.locales.length > 1 &&
                        `${aviso.local}: `}
                      {detalle}
                    </p>
                  </div>
                </li>
              );
            })}
          </ul>
        );
      }}
    </SegunConsulta>
  );
}
