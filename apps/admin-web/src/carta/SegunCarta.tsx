import { Landmark, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Link } from 'react-router';
import type { Consulta } from '../api/contexto';
import { SegunConsulta, Vacio } from '../componentes/Estados';

export function SegunCarta<T>(propiedades: {
  consulta: Consulta<T>;
  espera: string;
  explica?: string;
  icono: LucideIcon;
  children: (datos: T) => ReactNode;
}) {
  const { consulta } = propiedades;
  if (consulta.tipo === 'error' && consulta.problema.campos['fecha'] !== undefined) {
    return (
      <Vacio
        icono={Landmark}
        titulo="Tu empresa todavía no tiene régimen de impuestos"
        accion={<Link to="/configuracion/impuestos">Elegir el régimen</Link>}
      >
        Sin él no se puede calcular el margen.
      </Vacio>
    );
  }
  return <SegunConsulta {...propiedades} />;
}
