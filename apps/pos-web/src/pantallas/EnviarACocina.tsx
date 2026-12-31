import { ChefHat } from 'lucide-react';
import { useState } from 'react';
import { useAvisar } from '../componentes/avisar';
import { Boton } from '../componentes/Boton';
import { Hoja } from '../componentes/Hoja';
import type { Cuenta } from '../datos/tipos';
import { useHacer, usePersona } from '../estado/contexto';
import { enviarACocina } from '../operaciones/cocina';
import { cantidadDe } from './DetalleDeCuenta';

export function EnviarACocina({ cuenta, alCerrar }: { cuenta: Cuenta; alCerrar: () => void }) {
  const persona = usePersona();
  const avisar = useAvisar();
  const { hacer, ocupado } = useHacer();
  const pendientes = cuenta.lineas.filter(
    ({ tanda, parteDe }) => tanda === null && parteDe === null,
  );
  const [despues, setDespues] = useState<string[]>([]);
  const ahora = pendientes.filter(({ id }) => !despues.includes(id));
  return (
    <Hoja
      titulo="Enviar a cocina"
      alCerrar={alCerrar}
      pie={
        <Boton
          icono={ChefHat}
          variante="principal"
          grande
          ancho
          motivo={ocupado ? 'Enviando' : ahora.length === 0 ? 'Elige qué enviar' : null}
          onClick={() => {
            void hacer((puesto) =>
              enviarACocina(puesto, persona.id, {
                cuentaId: cuenta.id,
                lineaIds: ahora.map(({ id }) => id),
              }),
            ).then((enviada) => {
              if (!enviada) return;
              avisar('bien', 'Pedido enviado a cocina.');
              alCerrar();
            });
          }}
        >
          Enviar {ahora.length === pendientes.length ? 'todo' : String(ahora.length)}
        </Boton>
      }
    >
      <div className="interruptores">
        {pendientes.map((linea) => {
          const va = !despues.includes(linea.id);
          return (
            <button
              key={linea.id}
              type="button"
              role="switch"
              aria-checked={va}
              onClick={() => {
                setDespues(
                  va ? [...despues, linea.id] : despues.filter((lineaId) => lineaId !== linea.id),
                );
              }}
            >
              <span>
                {cantidadDe(linea)} {linea.nombre}
              </span>
              <small>{va ? 'Ahora' : 'Después'}</small>
              <i />
            </button>
          );
        })}
      </div>
    </Hoja>
  );
}
