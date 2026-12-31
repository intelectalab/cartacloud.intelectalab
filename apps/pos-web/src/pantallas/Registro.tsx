import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Campo } from '../componentes/Campo';
import { useHacer, useTienda } from '../estado/contexto';
import { mensajeDe } from '../mensajes';
import { registrarEquipo } from '../sincronizacion/registro';
import { Marco } from './Marco';

export function Registro() {
  const { servidor } = useTienda();
  const { hacer, ocupado } = useHacer();
  const [codigo, setCodigo] = useState('');
  const [nombre, setNombre] = useState('');
  const [problema, setProblema] = useState<string | null>(null);
  const motivo = ocupado
    ? 'Registrando'
    : codigo.trim() === '' || nombre.trim() === ''
      ? 'Escribe el código y un nombre para el equipo'
      : null;
  return (
    <Marco
      titulo="Registra este equipo"
      detalle="Crea el código en el panel, en la caja donde usarás este equipo. Solo esta vez necesitas internet."
    >
      <form
        className="formulario"
        onSubmit={(evento) => {
          evento.preventDefault();
          if (motivo !== null) return;
          setProblema(null);
          void hacer(
            (puesto) => registrarEquipo(puesto, servidor, { codigo, nombre }),
            (falla) => {
              setProblema(mensajeDe(falla));
              return true;
            },
          );
        }}
      >
        {problema !== null && (
          <p className="problema" role="alert">
            {problema}
          </p>
        )}
        <Campo nombre="Código" valor={codigo} alCambiar={setCodigo} grande enfocar />
        <Campo
          nombre="Nombre del equipo"
          valor={nombre}
          alCambiar={setNombre}
          ejemplo="PC de la entrada"
        />
        <Boton type="submit" variante="principal" grande ancho motivo={motivo}>
          Registrar
        </Boton>
      </form>
    </Marco>
  );
}
