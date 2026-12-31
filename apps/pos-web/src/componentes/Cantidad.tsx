import { Minus, Plus } from 'lucide-react';
import { Boton } from './Boton';

export function Cantidad({
  nombre,
  valor,
  minimo = 0,
  maximo = 999,
  alCambiar,
}: {
  nombre: string;
  valor: number;
  minimo?: number;
  maximo?: number;
  alCambiar: (valor: number) => void;
}) {
  return (
    <div className="cantidad" role="group" aria-label={nombre}>
      <Boton
        icono={Minus}
        nombre={`Menos ${nombre}`}
        motivo={valor <= minimo ? 'Ya está en el mínimo' : null}
        onClick={() => {
          alCambiar(valor - 1);
        }}
      />
      <output key={valor}>{valor}</output>
      <Boton
        icono={Plus}
        nombre={`Más ${nombre}`}
        motivo={valor >= maximo ? 'Ya está en el máximo' : null}
        onClick={() => {
          alCambiar(valor + 1);
        }}
      />
    </div>
  );
}
