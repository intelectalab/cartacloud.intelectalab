import { Globo } from './Globo';

export function Interruptor({
  nombre,
  encendido,
  motivo,
  alCambiar,
}: {
  nombre: string;
  encendido: boolean;
  motivo: string | null;
  alCambiar: () => void;
}) {
  return (
    <Globo texto={motivo ?? undefined}>
      <button
        type="button"
        role="switch"
        className="interruptor"
        aria-label={nombre}
        aria-checked={encendido}
        aria-disabled={motivo !== null || undefined}
        onClick={() => {
          if (motivo === null) alCambiar();
        }}
      >
        <i aria-hidden />
      </button>
    </Globo>
  );
}
