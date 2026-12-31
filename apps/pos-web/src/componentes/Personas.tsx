import type { Usuario } from '../datos/tipos';

const iniciales = (nombre: string): string =>
  nombre
    .split(/\s+/)
    .slice(0, 2)
    .map((parte) => parte.charAt(0).toUpperCase())
    .join('');

export function Personas({
  personas,
  alElegir,
}: {
  personas: readonly Usuario[];
  alElegir: (persona: Usuario) => void;
}) {
  return (
    <ul className="personas">
      {personas.map((persona) => (
        <li key={persona.id}>
          <button
            type="button"
            onClick={() => {
              alElegir(persona);
            }}
          >
            <i aria-hidden>{iniciales(persona.nombre)}</i>
            <span>{persona.nombre}</span>
          </button>
        </li>
      ))}
    </ul>
  );
}
