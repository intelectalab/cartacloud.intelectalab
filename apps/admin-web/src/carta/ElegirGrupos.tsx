import { MoveDown, MoveUp, X } from 'lucide-react';
import { useState } from 'react';
import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { PanelLateral } from '../componentes/Dialogo';
import { Relacion } from '../recursos/Relacion';
import { useNombres } from '../recursos/useTodo';
import type { Plato } from './tipos';

const MAXIMO = 20;

export function ElegirGrupos({
  plato,
  alCerrar,
  alTerminar,
}: {
  plato: Plato;
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const nombres = useNombres('gruposDeOpciones');
  const [inicial] = useState(() => plato.grupos.map(({ id }) => id));
  const [elegidos, setElegidos] = useState(inicial);
  const cambio = elegidos.join() !== inicial.join();
  const nombreDelGrupo = (id: number) =>
    nombres.get(String(id)) ?? plato.grupos.find((grupo) => grupo.id === id)?.nombre ?? '';
  const mover = (lugar: number, paso: number) => {
    const nuevos = [...elegidos];
    const [grupo] = nuevos.splice(lugar, 1);
    if (grupo !== undefined) nuevos.splice(lugar + paso, 0, grupo);
    setElegidos(nuevos);
  };
  const guardar = async () => {
    const ruta = `${RUTAS.productos.ruta}/${String(plato.id)}/modificador-grupos`;
    if ((await enviar('crear', ruta, { grupos: elegidos })) === null) return;
    avisar('bien', `Se guardaron las opciones de ${plato.nombre}.`);
    alTerminar();
  };
  return (
    <PanelLateral
      titulo={`Opciones de ${plato.nombre}`}
      alCerrar={alCerrar}
      pie={
        <>
          <Boton onClick={alCerrar}>Cancelar</Boton>
          <Boton
            variante="principal"
            motivo={enviando ? 'Guardando' : cambio ? null : 'Todavía no cambiaste nada'}
            onClick={() => {
              void guardar();
            }}
          >
            Guardar
          </Boton>
        </>
      }
    >
      <div className="campos">
        <AvisoDeProblema problema={problema} />
        {elegidos.length < MAXIMO && (
          <div className="campo">
            <span className="campo-nombre">Agregar un grupo</span>
            <Relacion
              recurso="gruposDeOpciones"
              nombre="Agregar un grupo"
              valor=""
              invalida={false}
              version={0}
              acepta={({ id }) => !elegidos.includes(Number(id))}
              alElegir={(id) => {
                setElegidos([...elegidos, Number(id)]);
              }}
            />
          </div>
        )}
        {elegidos.length > 0 && (
          <div className="campo">
            <span className="campo-nombre">En este orden se preguntan</span>
            <ol className="renglones">
              {elegidos.map((id, i) => {
                const nombre = nombreDelGrupo(id);
                return (
                  <li key={id}>
                    <span className="recortado">{nombre}</span>
                    <Boton
                      icono={MoveUp}
                      nombre={`Subir ${nombre}`}
                      variante="tenue"
                      motivo={i === 0 ? 'Ya es el primero' : null}
                      onClick={() => {
                        mover(i, -1);
                      }}
                    />
                    <Boton
                      icono={MoveDown}
                      nombre={`Bajar ${nombre}`}
                      variante="tenue"
                      motivo={i === elegidos.length - 1 ? 'Ya es el último' : null}
                      onClick={() => {
                        mover(i, 1);
                      }}
                    />
                    <Boton
                      icono={X}
                      nombre={`Quitar ${nombre}`}
                      variante="tenue"
                      onClick={() => {
                        setElegidos(elegidos.filter((otro) => otro !== id));
                      }}
                    />
                  </li>
                );
              })}
            </ol>
          </div>
        )}
      </div>
    </PanelLateral>
  );
}
