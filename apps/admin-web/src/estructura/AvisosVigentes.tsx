import {
  CircleCheck,
  ClockAlert,
  FileWarning,
  PackageMinus,
  PackageX,
  type LucideIcon,
} from 'lucide-react';
import { Link } from 'react-router';
import type { Consulta } from '../api/contexto';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { clases } from '../util/clases';
import { puedeVer, useSesion } from './sesion';

type Tipo = 'comprobante_rechazado' | 'caja_sin_cerrar' | 'stock_negativo' | 'stock_bajo';

export interface Aviso {
  tipo: Tipo;
  local_id: number;
  local: string;
  cantidad: number;
  nombres: string[];
}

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
    ver: 'ver=insumos',
  },
  stock_bajo: {
    uno: 'insumo por debajo de su mínimo',
    varios: 'insumos por debajo de su mínimo',
    icono: PackageMinus,
    grave: false,
    pantalla: 'insumos',
    ver: 'ver=insumos',
  },
};

const enLista = ({ nombres, cantidad }: Aviso) =>
  cantidad > nombres.length
    ? `${nombres.join(', ')} y ${String(cantidad - nombres.length)} más`
    : nombres.join(', ');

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
          ({ local_id }) => local === null || String(local_id) === local,
        );
        if (visibles.length === 0) {
          return <Vacio icono={CircleCheck} titulo="Nada pendiente por ahora" />;
        }
        return (
          <ul className="avisos-vigentes">
            {visibles.map((aviso) => {
              const { uno, varios, icono: Icono, grave, pantalla, ver } = PRESENTACION[aviso.tipo];
              const titulo = `${String(aviso.cantidad)} ${aviso.cantidad === 1 ? uno : varios}`;
              return (
                <li key={`${aviso.tipo}-${String(aviso.local_id)}`}>
                  <span className={clases('aviso-icono', grave && 'aviso-grave')}>
                    <Icono size={19} aria-hidden />
                  </span>
                  <div>
                    {puedeVer(sesion, pantalla) ? (
                      <Link
                        to={`/${pantalla}?local=${String(aviso.local_id)}&${ver}`}
                        onClick={alAbrir}
                      >
                        {titulo}
                      </Link>
                    ) : (
                      <strong>{titulo}</strong>
                    )}
                    <p>
                      {local === null && sesion.locales.length > 1 && `${aviso.local}: `}
                      {enLista(aviso)}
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
