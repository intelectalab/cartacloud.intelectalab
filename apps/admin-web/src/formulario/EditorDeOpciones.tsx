import { Plus, X } from 'lucide-react';
import { Boton } from '../componentes/Boton';
import { leerEscritas, OPCION_VACIA, type OpcionEscrita } from './opciones';

export function EditorDeOpciones({
  id,
  valor,
  alCambiar,
}: {
  id: string;
  valor: string;
  alCambiar: (valor: string) => void;
}) {
  const opciones = leerEscritas(valor);
  const guardar = (nuevas: readonly OpcionEscrita[]) => {
    alCambiar(JSON.stringify(nuevas));
  };
  const cambiar = (lugar: number, cambio: Partial<OpcionEscrita>) => {
    guardar(opciones.map((opcion, i) => (i === lugar ? { ...opcion, ...cambio } : opcion)));
  };
  return (
    <div className="opciones-escritas">
      {opciones.map((opcion, i) => (
        <div key={i} className="opcion-escrita">
          <div className="entrada">
            <input
              id={i === 0 ? id : undefined}
              type="text"
              autoComplete="off"
              maxLength={120}
              placeholder="Nombre"
              aria-label={`Opción ${String(i + 1)}`}
              value={opcion.nombre}
              onChange={(evento) => {
                cambiar(i, { nombre: evento.target.value });
              }}
            />
          </div>
          <div className="entrada">
            <input
              type="text"
              inputMode="decimal"
              autoComplete="off"
              placeholder="0.00"
              aria-label={`Precio adicional de la opción ${String(i + 1)}`}
              value={opcion.precio}
              onChange={(evento) => {
                cambiar(i, { precio: evento.target.value });
              }}
            />
            <span>soles</span>
          </div>
          <Boton
            icono={X}
            nombre={`Quitar la opción ${String(i + 1)}`}
            variante="tenue"
            motivo={opciones.length === 1 ? 'Necesitas al menos una' : null}
            onClick={() => {
              guardar(opciones.filter((_, lugar) => lugar !== i));
            }}
          />
        </div>
      ))}
      <Boton
        icono={Plus}
        motivo={opciones.length >= 50 ? 'Llegaste a 50 opciones' : null}
        onClick={() => {
          guardar([...opciones, OPCION_VACIA]);
        }}
      >
        Agregar opción
      </Boton>
    </div>
  );
}
