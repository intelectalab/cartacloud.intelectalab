import { CircleAlert, Hourglass, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import type { Consulta } from '../api/contexto';
import type { ProblemaDeApi } from '../api/problema';
import { useAbrirAyuda } from '../ayuda/contexto';
import { Boton } from './Boton';
import { Informacion } from './Informacion';

export function Vacio({
  icono: Icono = Hourglass,
  titulo,
  explica,
  children,
  accion,
}: {
  icono?: LucideIcon | undefined;
  titulo?: string;
  explica?: string | undefined;
  children?: ReactNode;
  accion?: ReactNode;
}) {
  return (
    <div className="vacio">
      <span className="vacio-icono">
        <Icono size={24} strokeWidth={1.6} aria-hidden />
      </span>
      {titulo !== undefined && (
        <div className="vacio-titulo">
          {titulo}
          {explica !== undefined && <Informacion sobre={titulo}>{explica}</Informacion>}
        </div>
      )}
      {children !== undefined && <p>{children}</p>}
      {accion}
    </div>
  );
}

export function Cargando() {
  return (
    <div className="cargando" role="status">
      <span className="solo-lector">Cargando</span>
      <i />
      <i />
      <i />
    </div>
  );
}

export function ErrorDeCarga({
  problema,
  reintentar,
}: {
  problema: ProblemaDeApi;
  reintentar?: () => void;
}) {
  const abrirAyuda = useAbrirAyuda();
  return (
    <div role="alert">
      <Vacio
        icono={CircleAlert}
        titulo={problema.titulo}
        accion={
          <div className="fila-de-botones">
            {reintentar && <Boton onClick={reintentar}>Reintentar</Boton>}
            {abrirAyuda && (
              <Boton variante="tenue" onClick={abrirAyuda}>
                Ver la guía
              </Boton>
            )}
          </div>
        }
      >
        {problema.detalle}
        {problema.referencia !== undefined && ` Código para soporte: ${problema.referencia}.`}
      </Vacio>
    </div>
  );
}

export function SegunConsulta<T>({
  consulta,
  espera,
  explica,
  icono,
  children,
}: {
  consulta: Consulta<T>;
  espera: string;
  explica?: string;
  icono?: LucideIcon | undefined;
  children: (datos: T) => ReactNode;
}) {
  if (consulta.tipo === 'sin_ruta') {
    return <Vacio icono={icono} titulo={espera} explica={explica} />;
  }
  if (consulta.tipo === 'cargando') return <Cargando />;
  if (consulta.tipo === 'error') {
    return <ErrorDeCarga problema={consulta.problema} reintentar={consulta.reintentar} />;
  }
  return children(consulta.datos);
}
