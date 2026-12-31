import { useId } from 'react';

export function Campo({
  nombre,
  valor,
  alCambiar,
  error,
  tipo = 'text',
  maximo = 80,
  completar,
  opcional = false,
}: {
  nombre: string;
  valor: string;
  alCambiar: (valor: string) => void;
  error?: string | undefined;
  tipo?: 'text' | 'tel';
  maximo?: number;
  completar?: 'name' | 'tel' | 'street-address';
  opcional?: boolean;
}) {
  const id = useId();
  return (
    <div className="campo">
      <label htmlFor={id}>
        {nombre}
        {opcional && <span> (opcional)</span>}
      </label>
      <input
        id={id}
        type={tipo}
        value={valor}
        maxLength={maximo}
        autoComplete={completar ?? 'off'}
        required={!opcional}
        aria-invalid={error !== undefined}
        aria-describedby={error === undefined ? undefined : `${id}-error`}
        onChange={(evento) => {
          alCambiar(evento.target.value);
        }}
      />
      {error !== undefined && (
        <p id={`${id}-error`} className="campo-error">
          {error}
        </p>
      )}
    </div>
  );
}
