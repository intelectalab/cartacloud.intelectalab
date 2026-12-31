import { Minus, Plus } from 'lucide-react';

export const Cantidad = ({
  valor,
  minimo,
  maximo,
  de,
  alCambiar,
}: {
  valor: number;
  minimo: number;
  maximo: number;
  de: string;
  alCambiar: (valor: number) => void;
}) => (
  <div className="cantidad" role="group" aria-label={`Cantidad de ${de}`}>
    <button
      type="button"
      aria-label={`Quitar uno de ${de}`}
      disabled={valor <= minimo}
      onClick={() => {
        alCambiar(valor - 1);
      }}
    >
      <Minus size={18} aria-hidden />
    </button>
    <output>{valor}</output>
    <button
      type="button"
      aria-label={`Agregar uno de ${de}`}
      disabled={valor >= maximo}
      onClick={() => {
        alCambiar(valor + 1);
      }}
    >
      <Plus size={18} aria-hidden />
    </button>
  </div>
);
