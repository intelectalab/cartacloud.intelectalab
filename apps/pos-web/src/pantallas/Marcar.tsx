import { LogIn, LogOut } from 'lucide-react';
import { useState } from 'react';
import { useAvisar } from '../componentes/avisar';
import { Boton } from '../componentes/Boton';
import { Hoja } from '../componentes/Hoja';
import { Personas } from '../componentes/Personas';
import { Pin } from '../componentes/Pin';
import type { TipoDeMarca, Usuario } from '../datos/tipos';
import { useAhora, useFoto, useHacer, useLugar } from '../estado/contexto';
import { mensajeDe } from '../mensajes';
import { marcar } from '../operaciones/marcacion';
import { duracion, horaCorta } from '../util/tiempo';

export function Marcar({ alCerrar }: { alCerrar: () => void }) {
  const { carta } = useFoto();
  const { empresa } = useLugar();
  const ahora = useAhora();
  const avisar = useAvisar();
  const { hacer, ocupado } = useHacer();
  const [persona, setPersona] = useState<Usuario | null>(null);
  const [tipo, setTipo] = useState<TipoDeMarca | null>(null);
  const [problema, setProblema] = useState<string | null>(null);

  if (persona === null) {
    return (
      <Hoja titulo="¿Quién marca?" alCerrar={alCerrar}>
        <Personas
          personas={carta.usuario
            .filter(({ pinHash }) => pinHash !== null)
            .sort((a, b) => a.nombre.localeCompare(b.nombre, 'es'))}
          alElegir={setPersona}
        />
      </Hoja>
    );
  }
  const ultima = carta.ultima_marca.find(({ id }) => id === persona.id);
  if (tipo === null) {
    const dentro = ultima?.tipo === 'entrada';
    return (
      <Hoja titulo={persona.nombre} alCerrar={alCerrar}>
        <p className="tenue">
          {ultima === undefined
            ? 'Sin marcas recientes'
            : `${dentro ? 'Entró' : 'Salió'} a las ${horaCorta(ultima.ocurridoEn, empresa.zonaHoraria)}, hace ${duracion(ahora - Date.parse(ultima.ocurridoEn))}`}
        </p>
        <div className="menu">
          {(['entrada', 'salida'] as const).map((cual) => (
            <Boton
              key={cual}
              icono={cual === 'entrada' ? LogIn : LogOut}
              variante={(cual === 'salida') === dentro ? 'principal' : 'secundario'}
              grande
              onClick={() => {
                setTipo(cual);
              }}
            >
              {cual === 'entrada' ? 'Marcar entrada' : 'Marcar salida'}
            </Boton>
          ))}
        </div>
      </Hoja>
    );
  }
  return (
    <Hoja titulo={`PIN de ${persona.nombre}`} alCerrar={alCerrar}>
      <Pin
        aceptar={tipo === 'entrada' ? 'Marcar entrada' : 'Marcar salida'}
        ocupado={ocupado}
        problema={problema}
        alAceptar={async (pin) => {
          setProblema(null);
          const marca = await hacer(
            (puesto) => marcar(puesto, { usuarioId: persona.id, pin, tipo }),
            (falla) => {
              setProblema(mensajeDe(falla));
              return true;
            },
          );
          if (!marca) return;
          avisar(
            'bien',
            `${tipo === 'entrada' ? 'Entrada' : 'Salida'} a las ${horaCorta(marca.ocurridoEn, empresa.zonaHoraria)}`,
          );
          alCerrar();
        }}
      />
    </Hoja>
  );
}
