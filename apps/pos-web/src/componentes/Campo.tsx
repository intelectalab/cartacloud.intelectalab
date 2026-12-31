import { useId } from 'react';
import { clases } from '../util/clases';

export function Campo({
  nombre,
  valor,
  alCambiar,
  ejemplo,
  teclado,
  largo = 120,
  grande,
  enfocar,
  ocultarNombre,
}: {
  nombre: string;
  valor: string;
  alCambiar: (valor: string) => void;
  ejemplo?: string;
  teclado?: 'numeric' | 'decimal';
  largo?: number;
  grande?: boolean;
  enfocar?: boolean;
  ocultarNombre?: boolean;
}) {
  const id = useId();
  return (
    <div className="campo">
      <label htmlFor={id} className={ocultarNombre ? 'solo-lector' : undefined}>
        {nombre}
      </label>
      <input
        id={id}
        className={clases('entrada', grande && 'entrada-grande')}
        value={valor}
        placeholder={ejemplo}
        inputMode={teclado}
        maxLength={largo}
        autoComplete="off"
        spellCheck={false}
        autoFocus={enfocar}
        onChange={(evento) => {
          alCambiar(evento.target.value);
        }}
      />
    </div>
  );
}
