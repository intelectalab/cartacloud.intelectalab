import { KeyRound, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { Boton } from '../componentes/Boton';
import { Confirmacion, PanelLateral } from '../componentes/Dialogo';
import { ParaCopiar } from '../componentes/ParaCopiar';
import { CampoDeAcceso } from './CampoDeAcceso';
import { CodigoQr } from './CodigoQr';

export const RUTA_DEL_SEGUNDO_FACTOR = `${RUTAS.sesion.ruta}/segundo-factor`;

export interface Preparado {
  secreto: string;
  direccion: string;
}

export function ActivarSegundoFactor({
  preparado,
  alCerrar,
  alTerminar,
}: {
  preparado: Preparado;
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const confirmacion = useEnvio();
  const avisar = useAvisar();
  const [codigo, setCodigo] = useState('');

  const motivo = confirmacion.enviando
    ? 'Comprobando'
    : codigo.length === 6
      ? null
      : 'Escribe las 6 cifras';
  const confirmar = async () => {
    if (motivo !== null) return;
    if (
      !(await confirmacion.enviar('crear', `${RUTA_DEL_SEGUNDO_FACTOR}/confirmacion`, { codigo }))
    ) {
      setCodigo('');
      return;
    }
    avisar('bien', 'La verificación en dos pasos está activa.');
    alTerminar();
  };

  return (
    <PanelLateral
      titulo="Verificación en dos pasos"
      alCerrar={alCerrar}
      pie={
        <>
          <Boton onClick={alCerrar}>Cancelar</Boton>
          <Boton
            variante="principal"
            motivo={motivo}
            onClick={() => {
              void confirmar();
            }}
          >
            Activar
          </Boton>
        </>
      }
    >
      <form
        className="pasos-con-codigo"
        noValidate
        onSubmit={(evento) => {
          evento.preventDefault();
          void confirmar();
        }}
      >
        <button type="submit" hidden aria-hidden tabIndex={-1} />

        <h3>1. Escanea con tu app de códigos</h3>
        <CodigoQr texto={preparado.direccion} nombre="Código para tu app" />
        <div className="campo">
          <span className="campo-nombre">¿No puedes escanear? Escribe esta clave en tu app</span>
          <ParaCopiar nombre="Clave para tu app" texto={preparado.secreto} />
        </div>
        <h3>2. Escribe el código que te muestra</h3>
        <AvisoDeProblema problema={confirmacion.problema} />
        <CampoDeAcceso
          nombre="Código de 6 cifras"
          icono={ShieldCheck}
          tipo="codigo"
          completar="one-time-code"
          valor={codigo}
          alCambiar={setCodigo}
        />
      </form>
    </PanelLateral>
  );
}

export function QuitarSegundoFactor({
  alCerrar,
  alTerminar,
}: {
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const [contrasena, setContrasena] = useState('');
  const motivo = enviando ? 'Desactivando' : contrasena === '' ? 'Escribe tu contraseña' : null;
  const equivocada = problema?.codigo === 'codigo_invalido';
  const quitar = async () => {
    if (motivo !== null) return;
    if (!(await enviar('crear', `${RUTA_DEL_SEGUNDO_FACTOR}/baja`, { contrasena }))) return;
    avisar('bien', 'La verificación en dos pasos está desactivada.');
    alTerminar();
  };
  return (
    <Confirmacion
      titulo="Desactivar la verificación en dos pasos"
      aceptar="Desactivar"
      peligro
      motivo={motivo}
      alCancelar={alCerrar}
      alAceptar={() => {
        void quitar();
      }}
    >
      <p>Bastará tu contraseña para entrar a tu cuenta.</p>
      <AvisoDeProblema problema={equivocada ? null : problema} />
      <form
        noValidate
        onSubmit={(evento) => {
          evento.preventDefault();
          void quitar();
        }}
      >
        <CampoDeAcceso
          nombre="Tu contraseña"
          icono={KeyRound}
          tipo="password"
          completar="current-password"
          valor={contrasena}
          alCambiar={setContrasena}
          error={equivocada ? 'La contraseña no coincide.' : undefined}
        />
      </form>
    </Confirmacion>
  );
}
