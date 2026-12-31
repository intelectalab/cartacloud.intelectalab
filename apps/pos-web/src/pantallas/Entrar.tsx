import { ArrowLeft, Clock3, Users } from 'lucide-react';
import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Personas } from '../componentes/Personas';
import { Pin } from '../componentes/Pin';
import { Vacio } from '../componentes/Vacio';
import type { Usuario } from '../datos/tipos';
import { useFoto, useHacer, useLugar } from '../estado/contexto';
import { mensajeDe } from '../mensajes';
import { entrar } from '../operaciones/sesion';
import { Marcar } from './Marcar';
import { Marco } from './Marco';

export function Entrar({ alEntrar }: { alEntrar: (id: number) => void }) {
  const { carta } = useFoto();
  const { local } = useLugar();
  const { hacer, ocupado } = useHacer();
  const [elegida, setElegida] = useState<Usuario | null>(null);
  const [problema, setProblema] = useState<string | null>(null);
  const [vez, setVez] = useState(0);
  const [marcando, setMarcando] = useState(false);

  const probar = async (persona: Usuario, pin: string | null) => {
    setProblema(null);
    const hecho = await hacer(
      (puesto) => entrar(puesto, persona.id, pin),
      (motivo) => {
        setProblema(mensajeDe(motivo));
        setVez((actual) => actual + 1);
        return true;
      },
    );
    if (hecho) alEntrar(hecho.id);
  };

  if (elegida !== null) {
    return (
      <Marco titulo={`Hola, ${elegida.nombre.split(' ')[0] ?? ''}`} detalle="Escribe tu PIN">
        {elegida.pidePin && elegida.pinHash === null ? (
          <Vacio icono={Users} titulo="Todavía no tienes PIN">
            Pide que lo creen en el panel, en Personas.
          </Vacio>
        ) : (
          <Pin
            key={vez}
            aceptar="Entrar"
            ocupado={ocupado}
            problema={problema}
            alAceptar={(pin) => probar(elegida, pin)}
          />
        )}
        <Boton
          icono={ArrowLeft}
          variante="tenue"
          onClick={() => {
            setElegida(null);
            setProblema(null);
          }}
        >
          Soy otra persona
        </Boton>
      </Marco>
    );
  }
  return (
    <Marco titulo="¿Quién atiende?" detalle={local.nombre}>
      {carta.usuario.length === 0 ? (
        <Vacio icono={Users} titulo="Aún no hay personas en este local">
          Agrégalas en el panel y conecta este equipo a internet.
        </Vacio>
      ) : (
        <Personas
          personas={[...carta.usuario].sort((a, b) => a.nombre.localeCompare(b.nombre, 'es'))}
          alElegir={(persona) => {
            if (persona.pidePin) setElegida(persona);
            else void probar(persona, null);
          }}
        />
      )}
      {carta.usuario.length > 0 && (
        <Boton
          icono={Clock3}
          grande
          ancho
          onClick={() => {
            setMarcando(true);
          }}
        >
          Marcar entrada o salida
        </Boton>
      )}
      {marcando && (
        <Marcar
          alCerrar={() => {
            setMarcando(false);
          }}
        />
      )}
    </Marco>
  );
}
