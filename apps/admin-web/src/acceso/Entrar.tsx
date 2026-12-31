import { ArrowLeft, KeyRound, Mail, ShieldCheck } from 'lucide-react';
import { useState, type SubmitEvent } from 'react';
import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { Boton } from '../componentes/Boton';
import { Informacion } from '../componentes/Informacion';
import { CampoDeAcceso } from './CampoDeAcceso';
import { useAlmacenDeToken } from './contexto';
import { MarcoDeAcceso } from './MarcoDeAcceso';

const PIDE_CODIGO = 'falta_segundo_factor';

function Formulario({ alReiniciar }: { alReiniciar: () => void }) {
  const almacen = useAlmacenDeToken();
  const { enviar, enviando, problema } = useEnvio();
  const [correo, setCorreo] = useState('');
  const [contrasena, setContrasena] = useState('');
  const [codigo, setCodigo] = useState('');
  const [conCodigo, setConCodigo] = useState(false);
  const pideCodigo = conCodigo || problema?.codigo === PIDE_CODIGO;
  const motivo = enviando
    ? 'Ingresando'
    : pideCodigo
      ? codigo.length === 6
        ? null
        : 'Escribe las 6 cifras'
      : correo.trim() === '' || contrasena === ''
        ? 'Escribe tu correo y tu contraseña'
        : null;

  const entrar = async (evento: SubmitEvent) => {
    evento.preventDefault();
    if (motivo !== null) return;
    setConCodigo(pideCodigo);
    const hecho = await enviar('crear', RUTAS.sesion.ruta, {
      correo: correo.trim(),
      contrasena,
      ...(pideCodigo ? { codigo } : {}),
    });
    const respuesta = hecho?.respuesta as { token?: unknown } | undefined;
    if (typeof respuesta?.token === 'string') almacen.guardar(respuesta.token);
    else setCodigo('');
  };

  return (
    <MarcoDeAcceso titulo={pideCodigo ? 'Confirma que eres tú' : 'Inicia sesión'}>
      <form
        className="acceso-formulario"
        noValidate
        onSubmit={(evento) => {
          void entrar(evento);
        }}
      >
        <AvisoDeProblema problema={problema?.codigo === PIDE_CODIGO ? null : problema} />
        {pideCodigo ? (
          <CampoDeAcceso
            key="codigo"
            nombre="Código de tu aplicación"
            icono={ShieldCheck}
            tipo="codigo"
            completar="one-time-code"
            valor={codigo}
            alCambiar={setCodigo}
            enfocar
          />
        ) : (
          <>
            <CampoDeAcceso
              key="correo"
              nombre="Correo"
              icono={Mail}
              tipo="email"
              completar="username"
              valor={correo}
              alCambiar={setCorreo}
            />
            <CampoDeAcceso
              key="contrasena"
              nombre="Contraseña"
              icono={KeyRound}
              tipo="password"
              completar="current-password"
              valor={contrasena}
              alCambiar={setContrasena}
            />
          </>
        )}
        <Boton type="submit" variante="principal" motivo={motivo}>
          Ingresar
        </Boton>
        {pideCodigo ? (
          <Boton icono={ArrowLeft} variante="tenue" onClick={alReiniciar}>
            Usar otra cuenta
          </Boton>
        ) : (
          <p className="acceso-nota">
            ¿Olvidaste tu contraseña?
            <Informacion sobre="recuperar tu contraseña">
              Pide un enlace nuevo a quien administra las personas en tu empresa.
            </Informacion>
          </p>
        )}
      </form>
    </MarcoDeAcceso>
  );
}

export function Entrar() {
  const [vez, setVez] = useState(0);
  return (
    <Formulario
      key={vez}
      alReiniciar={() => {
        setVez(vez + 1);
      }}
    />
  );
}
