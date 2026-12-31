import { CampoDeAcceso } from '@panel/acceso/CampoDeAcceso';
import { useEnvio } from '@panel/api/contexto';
import { RUTAS } from '@panel/api/rutas';
import { useAvisar } from '@panel/componentes/Avisos';
import { AvisoDeProblema } from '@panel/componentes/AvisoDeProblema';
import { Boton } from '@panel/componentes/Boton';
import { PanelLateral } from '@panel/componentes/Dialogo';
import { EyeOff, KeyRound, PlugZap, RefreshCw } from 'lucide-react';
import { useState } from 'react';

const NOTAS = [
  { icono: PlugZap, texto: 'Se prueba con OpenAI antes de guardarla' },
  { icono: EyeOff, texto: 'Queda cifrada y no se vuelve a mostrar' },
  { icono: RefreshCw, texto: 'Reemplaza a la anterior en todos los restaurantes' },
];

export function GuardarClave({
  alCerrar,
  alTerminar,
}: {
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const [clave, setClave] = useState('');
  const motivo = enviando
    ? 'Probando la clave con OpenAI'
    : clave.trim() === ''
      ? 'Pega la clave'
      : null;
  const guardar = async () => {
    if (motivo !== null) return;
    const hecho = await enviar('crear', `${RUTAS.inteligencia.ruta}/clave`, {
      clave: clave.trim(),
    });
    if (hecho === null) return;
    setClave('');
    avisar('bien', 'La clave funciona y quedó guardada');
    alTerminar();
  };
  const error = problema?.campos['clave'];
  return (
    <PanelLateral
      titulo="Clave de OpenAI"
      alCerrar={alCerrar}
      pie={
        <>
          <Boton onClick={alCerrar}>Cancelar</Boton>
          <Boton
            variante="principal"
            motivo={motivo}
            onClick={() => {
              void guardar();
            }}
          >
            Probar y guardar
          </Boton>
        </>
      }
    >
      <form
        className="pasos-con-codigo"
        noValidate
        onSubmit={(evento) => {
          evento.preventDefault();
          void guardar();
        }}
      >
        <AvisoDeProblema problema={error === undefined ? problema : null} />
        <CampoDeAcceso
          nombre="Clave"
          icono={KeyRound}
          tipo="password"
          completar="off"
          valor={clave}
          alCambiar={setClave}
          error={error}
        />
        <ul className="renglones">
          {NOTAS.map(({ icono: Icono, texto }) => (
            <li key={texto}>
              <span className="renglon-icono">
                <Icono size={19} aria-hidden />
              </span>
              <span>{texto}</span>
            </li>
          ))}
        </ul>
      </form>
    </PanelLateral>
  );
}
