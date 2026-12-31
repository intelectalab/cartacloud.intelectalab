import { useId, useState, type ReactNode, type SubmitEvent } from 'react';
import { useEnvio } from '../api/contexto';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { PanelLateral } from '../componentes/Dialogo';
import { Campo } from '../formulario/Campo';
import {
  desdeBorrador,
  type Borrador,
  type DefinicionDeCampo,
  type Errores,
  type Registro,
} from '../formulario/campos';

export interface Envio {
  metodo: 'crear' | 'modificar';
  ruta: string;
  cuerpo: unknown;
}

export function FormularioLateral({
  titulo,
  campos,
  inicial,
  aviso,
  envioDe,
  children,
  alCerrar,
  alTerminar,
}: {
  titulo: string;
  campos: readonly DefinicionDeCampo[];
  inicial: Borrador;
  aviso: string;
  envioDe: (valores: Registro) => Envio;
  children?: ReactNode;
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const id = useId();
  const [borrador, setBorrador] = useState(inicial);
  const [errores, setErrores] = useState<Errores>({});

  const guardar = async (evento: SubmitEvent) => {
    evento.preventDefault();
    if (enviando) return;
    const { valores, errores: hallados } = desdeBorrador(campos, borrador);
    setErrores(hallados);
    if (Object.keys(hallados).length > 0) return;
    const { metodo, ruta, cuerpo } = envioDe(valores);
    if ((await enviar(metodo, ruta, cuerpo)) === null) return;
    avisar('bien', aviso);
    alTerminar();
  };

  return (
    <PanelLateral
      titulo={titulo}
      alCerrar={alCerrar}
      pie={
        <>
          <Boton onClick={alCerrar}>Cancelar</Boton>
          <Boton
            variante="principal"
            motivo={enviando ? 'Guardando' : null}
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
        {campos.map((campo) => (
          <Campo
            key={campo.clave}
            campo={campo}
            valor={borrador[campo.clave] ?? ''}
            error={errores[campo.clave] ?? problema?.campos[campo.clave]}
            alCambiar={(nuevo) => {
              setBorrador((antes) => ({ ...antes, [campo.clave]: nuevo }));
              setErrores(({ [campo.clave]: _corregido, ...resto }) => resto);
            }}
          />
        ))}
        {children}
      </form>
    </PanelLateral>
  );
}
