import { ListaDesplegable } from '../componentes/ListaDesplegable';
import { diaConNombre } from './tipos';

export function ElegirDia({
  dias,
  elegido,
  alElegir,
}: {
  dias: readonly { fecha: string }[];
  elegido: string;
  alElegir: (dia: string) => void;
}) {
  return (
    <ListaDesplegable
      nombre="Día"
      valor={elegido}
      opciones={dias.map(({ fecha }) => ({ valor: fecha, nombre: diaConNombre(fecha) }))}
      alElegir={alElegir}
    />
  );
}
