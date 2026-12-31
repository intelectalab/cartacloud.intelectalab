import { KeyRound } from 'lucide-react';
import { useId, useState, type SubmitEvent } from 'react';
import { CampoDeAcceso } from '../acceso/CampoDeAcceso';
import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { PanelLateral } from '../componentes/Dialogo';
import type { Persona } from './tipos';

const MINIMO = 4;

export function PonerPin({
  persona,
  alCerrar,
  alTerminar,
}: {
  persona: Persona;
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const avisar = useAvisar();
  const { enviar, enviando, problema } = useEnvio();
  const id = useId();
  const [pin, setPin] = useState('');
  const motivo = enviando ? 'Guardando' : pin.length < MINIMO ? 'Escribe de 4 a 6 números' : null;

  const guardar = async (evento: SubmitEvent) => {
    evento.preventDefault();
    if (motivo !== null) return;
    const ruta = `${RUTAS.usuarios.ruta}/${String(persona.id)}/pin`;
    if ((await enviar('crear', ruta, { pin })) === null) return;
    avisar('bien', `${persona.nombre} ya puede usar su PIN nuevo.`);
    alTerminar();
  };

  return (
    <PanelLateral
      titulo={`PIN de ${persona.nombre}`}
      alCerrar={alCerrar}
      pie={
        <>
          <Boton onClick={alCerrar}>Cancelar</Boton>
          <Boton
            variante="principal"
            motivo={motivo}
            onClick={() => {
              document.querySelector<HTMLFormElement>(`[id="${id}"]`)?.requestSubmit();
            }}
          >
            Guardar
          </Boton>
        </>
      }
    >
      <form
        id={id}
        className="campos"
        noValidate
        onSubmit={(evento) => {
          void guardar(evento);
        }}
      >
        <AvisoDeProblema problema={problema} />
        <CampoDeAcceso
          nombre="PIN de 4 a 6 números"
          icono={KeyRound}
          tipo="codigo"
          completar="off"
          valor={pin}
          error={problema?.campos['pin']}
          enfocar
          alCambiar={setPin}
        />
        <p className="tenue">Díselo solo a {persona.nombre}. No se vuelve a mostrar.</p>
      </form>
    </PanelLateral>
  );
}
