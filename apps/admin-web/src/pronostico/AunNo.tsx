import { CalendarClock, PackageOpen } from 'lucide-react';
import { Vacio } from '../componentes/Estados';
import type { Estado } from './tipos';

const FALTA: Partial<Record<Estado, string>> = {
  faltan_dias: 'con ventas',
  faltan_ventas: 'con ventas',
  faltan_marcas: 'con marcas de entrada y salida',
};

export function AunNo({ estado, faltan = 0 }: { estado: Estado; faltan?: number }) {
  if (estado === 'no_incluido') {
    return (
      <Vacio icono={PackageOpen} titulo="Tu plan no incluye esta función">
        Para sumarla, comunícate con soporte.
      </Vacio>
    );
  }
  return (
    <Vacio
      icono={CalendarClock}
      titulo={`${faltan === 1 ? 'Falta 1 día' : `Faltan ${String(faltan)} días`} ${FALTA[estado] ?? ''}`}
    >
      Con menos historia sería adivinar. Aparecerá aquí cuando se complete.
    </Vacio>
  );
}
