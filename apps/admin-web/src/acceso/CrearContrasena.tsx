import { Check, Circle, KeyRound, Link2Off } from 'lucide-react';
import { useEffect, useState, type SubmitEvent } from 'react';
import { useLocation, useNavigate } from 'react-router';
import { useEnvio } from '../api/contexto';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { Boton } from '../componentes/Boton';
import { Vacio } from '../componentes/Estados';
import { clases } from '../util/clases';
import { CampoDeAcceso } from './CampoDeAcceso';
import { useAlmacenDeToken } from './contexto';
import { MarcoDeAcceso } from './MarcoDeAcceso';

const MINIMO = 10;
const MAXIMO = 72;
const RUTA = '/v1/acceso/contrasena';
const pesoDe = (texto: string) => new TextEncoder().encode(texto).length;

function Formulario({ enlace }: { enlace: string }) {
  const almacen = useAlmacenDeToken();
  const navegar = useNavigate();
  const { enviar, enviando, problema } = useEnvio();
  const [contrasena, setContrasena] = useState('');
  const [repetida, setRepetida] = useState('');
  const [lista, setLista] = useState(false);

  useEffect(() => {
    window.history.replaceState(window.history.state, '', window.location.pathname);
  }, []);

  const reglas = [
    {
      texto: `${String(MINIMO)} caracteres o más`,
      cumple: contrasena.length >= MINIMO && pesoDe(contrasena) <= MAXIMO,
    },
    { texto: 'Las dos coinciden', cumple: contrasena !== '' && contrasena === repetida },
  ];
  const motivo = enviando
    ? 'Guardando'
    : reglas.every(({ cumple }) => cumple)
      ? null
      : 'Cumple las dos condiciones';
  const salir = () => {
    almacen.olvidar();
    void navegar('/ingresar', { replace: true });
  };

  if (lista) {
    return (
      <Vacio
        icono={Check}
        titulo="Tu contraseña está lista"
        accion={
          <Boton variante="principal" onClick={salir}>
            Iniciar sesión
          </Boton>
        }
      />
    );
  }
  if (enlace === '' || problema?.codigo === 'enlace_vencido') {
    return (
      <Vacio
        icono={Link2Off}
        titulo="Este enlace ya no sirve"
        accion={<Boton onClick={salir}>Ir al inicio de sesión</Boton>}
      >
        Pide uno nuevo a quien administra tu empresa.
      </Vacio>
    );
  }
  const guardar = async (evento: SubmitEvent) => {
    evento.preventDefault();
    if (motivo !== null) return;
    if (await enviar('crear', RUTA, { enlace, contrasena })) setLista(true);
  };
  return (
    <form
      className="acceso-formulario"
      noValidate
      onSubmit={(evento) => {
        void guardar(evento);
      }}
    >
      <AvisoDeProblema problema={problema} />
      <CampoDeAcceso
        nombre="Contraseña nueva"
        icono={KeyRound}
        tipo="password"
        completar="new-password"
        valor={contrasena}
        alCambiar={setContrasena}
      />
      <CampoDeAcceso
        nombre="Repite la contraseña"
        icono={KeyRound}
        tipo="password"
        completar="new-password"
        valor={repetida}
        alCambiar={setRepetida}
      />
      <ul className="reglas">
        {reglas.map(({ texto, cumple }) => (
          <li key={texto} className={clases(cumple && 'cumple')}>
            {cumple ? <Check size={16} aria-hidden /> : <Circle size={16} aria-hidden />}
            {texto}
            <span className="solo-lector">{cumple ? 'Listo' : 'Falta'}</span>
          </li>
        ))}
      </ul>
      <Boton type="submit" variante="principal" motivo={motivo}>
        Guardar contraseña
      </Boton>
    </form>
  );
}

export function CrearContrasena() {
  const { hash } = useLocation();
  return (
    <MarcoDeAcceso titulo="Crea tu contraseña">
      <Formulario key={hash} enlace={hash.slice(1)} />
    </MarcoDeAcceso>
  );
}
