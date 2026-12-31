import { useId, useState, type ReactNode, type SubmitEvent } from 'react';
import type { ProblemaDeApi } from '../api/problema';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { Boton } from '../componentes/Boton';
import { PanelLateral } from '../componentes/Dialogo';
import { ConfirmarDescarte } from '../componentes/SinGuardar';

export function PanelDeEnvio({
  titulo,
  guardar = 'Guardar',
  motivo = null,
  enviando,
  problema,
  conCambios,
  alEnviar,
  alCerrar,
  children,
}: {
  titulo: string;
  guardar?: string;
  motivo?: string | null;
  enviando: boolean;
  problema: ProblemaDeApi | null;
  conCambios: boolean;
  alEnviar: () => void;
  alCerrar: () => void;
  children: ReactNode;
}) {
  const id = useId();
  const [descartar, setDescartar] = useState(false);
  const impide = enviando ? 'Guardando' : motivo;
  const cerrar = () => {
    if (conCambios) setDescartar(true);
    else alCerrar();
  };
  return (
    <>
      <PanelLateral
        titulo={titulo}
        alCerrar={cerrar}
        pie={
          <>
            <Boton onClick={cerrar}>Cancelar</Boton>
            <Boton
              variante="principal"
              motivo={impide}
              onClick={() => {
                document.querySelector<HTMLFormElement>(`[id="${id}"]`)?.requestSubmit();
              }}
            >
              {guardar}
            </Boton>
          </>
        }
      >
        <form
          id={id}
          className="campos"
          noValidate
          onSubmit={(evento: SubmitEvent) => {
            evento.preventDefault();
            if (impide === null) alEnviar();
          }}
        >
          <AvisoDeProblema problema={problema} />
          {children}
        </form>
      </PanelLateral>
      {descartar && (
        <ConfirmarDescarte
          alDescartar={alCerrar}
          alSeguir={() => {
            setDescartar(false);
          }}
        />
      )}
    </>
  );
}
