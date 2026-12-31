import { Merge } from 'lucide-react';
import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Hoja } from '../componentes/Hoja';
import { Vacio } from '../componentes/Vacio';
import type { Cuenta } from '../datos/tipos';
import { nombreDeCuenta } from '../estado/calculos';
import { useFoto, useHacer, usePersona } from '../estado/contexto';
import { totalesDe } from '../dominio/totales';
import { transferir, unir } from '../operaciones/cuentas';
import { soles } from '../util/dinero';

export function MoverCuenta({
  cuenta,
  modo,
  alMover,
  alCerrar,
}: {
  cuenta: Cuenta;
  modo: 'unir' | 'transferir';
  alMover: (cuenta: Cuenta) => void;
  alCerrar: () => void;
}) {
  const foto = useFoto();
  const persona = usePersona();
  const { hacer, ocupado } = useHacer();
  const [elegidas, setElegidas] = useState<string[]>([]);
  const seguir = (hecha: Cuenta | undefined) => {
    if (hecha) alMover(hecha);
  };

  if (modo === 'transferir') {
    const ambientes = foto.carta.ambiente.filter(({ cajaId }) => cajaId === foto.equipo?.cajaId);
    const libres = foto.carta.mesa
      .filter(({ ambienteId }) => ambientes.some(({ id }) => id === ambienteId))
      .filter(({ id }) => !foto.cuentas.some(({ mesaId }) => mesaId === id))
      .sort((a, b) => a.numero - b.numero);
    return (
      <Hoja titulo="Elige una mesa libre" alCerrar={alCerrar}>
        {libres.length === 0 && (
          <Vacio icono={Merge} titulo="No hay mesas libres">
            Puedes unir esta cuenta con otra mesa.
          </Vacio>
        )}
        {ambientes.map(({ id, nombre }) => {
          const suyas = libres.filter(({ ambienteId }) => ambienteId === id);
          return (
            suyas.length > 0 && (
              <fieldset key={id} className="grupo grupo-mesas">
                <legend>{nombre}</legend>
                {suyas.map((mesa) => (
                  <Boton
                    key={mesa.id}
                    grande
                    nombre={`Mesa ${String(mesa.numero)}`}
                    motivo={ocupado ? 'Cambiando' : null}
                    onClick={() => {
                      void hacer((puesto) =>
                        transferir(puesto, persona.id, { cuentaId: cuenta.id, mesaId: mesa.id }),
                      ).then(seguir);
                    }}
                  >
                    {mesa.numero}
                  </Boton>
                ))}
              </fieldset>
            )
          );
        })}
      </Hoja>
    );
  }

  const otras = foto.cuentas.filter(({ id, canal }) => id !== cuenta.id && canal === cuenta.canal);
  return (
    <Hoja
      titulo={`Unir con ${nombreDeCuenta(foto, cuenta).toLowerCase()}`}
      alCerrar={alCerrar}
      pie={
        <Boton
          variante="principal"
          grande
          ancho
          motivo={ocupado ? 'Uniendo' : elegidas.length === 0 ? 'Elige qué cuentas unir' : null}
          onClick={() => {
            void hacer((puesto) => unir(puesto, persona.id, [cuenta.id, ...elegidas])).then(seguir);
          }}
        >
          Unir cuentas
        </Boton>
      }
    >
      {otras.length === 0 ? (
        <Vacio icono={Merge} titulo="No hay otra cuenta abierta" />
      ) : (
        <div className="grupo">
          {otras.map((otra) => (
            <button
              key={otra.id}
              type="button"
              className="opcion"
              aria-pressed={elegidas.includes(otra.id)}
              onClick={() => {
                setElegidas(
                  elegidas.includes(otra.id)
                    ? elegidas.filter((id) => id !== otra.id)
                    : [...elegidas, otra.id],
                );
              }}
            >
              <span>{nombreDeCuenta(foto, otra)}</span>
              <em>{soles(totalesDe(otra).consumoCent)}</em>
            </button>
          ))}
        </div>
      )}
      <p className="tenue">Todo queda en la mesa de menor número y las demás se liberan.</p>
    </Hoja>
  );
}
