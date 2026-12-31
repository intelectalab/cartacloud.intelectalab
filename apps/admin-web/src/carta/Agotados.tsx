import { CircleSlash, Plus } from 'lucide-react';
import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { PanelLateral } from '../componentes/Dialogo';
import { ListaDesplegable } from '../componentes/ListaDesplegable';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { useSesion } from '../estructura/sesion';
import { Relacion } from '../recursos/Relacion';
import { useNombres } from '../recursos/useTodo';
import { fechaCorta } from '../util/formato';
import type { Agotado } from './tipos';
import { useAgotados } from './useAgotados';

export function Agotados() {
  const todos = useSesion().locales;
  const nombres = useNombres('productos');
  const { consulta, enviando, locales, marcar, retirar } = useAgotados();
  const unico = locales.length === 1 ? (locales[0]?.id ?? null) : null;
  const [abierto, setAbierto] = useState(false);
  const [plato, setPlato] = useState('');
  const [elegido, setElegido] = useState<string | null>(null);
  const local = elegido ?? unico;
  const nombreDelPlato = (id: number | string) => nombres.get(String(id)) ?? 'Plato';
  const cerrar = () => {
    setAbierto(false);
    setPlato('');
    setElegido(null);
  };
  const guardar = async () => {
    if (await marcar(Number(local), Number(plato), nombreDelPlato(plato))) cerrar();
  };
  return (
    <>
      <TablaCompleta<Agotado>
        nombre="agotados"
        consulta={consulta}
        filasDe={consulta.tipo === 'lista' ? consulta.datos : []}
        vacia="Todo está disponible"
        icono={CircleSlash}
        claveDe={({ id }) => String(id)}
        destinoDe={({ producto_id }) => `/carta/platos/${String(producto_id)}`}
        columnas={[
          { id: 'plato', titulo: 'Plato', valor: ({ producto_id }) => nombreDelPlato(producto_id) },
          {
            id: 'local',
            titulo: 'Local',
            valor: ({ local_id }) =>
              todos.find(({ id }) => id === String(local_id))?.nombre ?? 'Otro local',
          },
          {
            id: 'desde',
            titulo: 'Agotado desde',
            valor: ({ desde }) => desde,
            celda: ({ desde }) => fechaCorta(desde),
          },
        ]}
        accionesDe={({ id, producto_id }) => [
          {
            tipo: 'reactivar',
            nombre: 'Volver a vender',
            motivo: enviando ? 'Guardando' : null,
            alUsar: () => {
              void retirar(id, nombreDelPlato(producto_id));
            },
          },
        ]}
        accionPrincipal={
          <Boton
            icono={Plus}
            variante="principal"
            onClick={() => {
              setAbierto(true);
            }}
          >
            Marcar agotado
          </Boton>
        }
      />
      {abierto && (
        <PanelLateral
          titulo="Marcar agotado"
          alCerrar={cerrar}
          pie={
            <>
              <Boton onClick={cerrar}>Cancelar</Boton>
              <Boton
                variante="principal"
                motivo={
                  enviando
                    ? 'Guardando'
                    : plato === ''
                      ? 'Elige un plato'
                      : local === null
                        ? 'Elige un local'
                        : null
                }
                onClick={() => {
                  void guardar();
                }}
              >
                Marcar agotado
              </Boton>
            </>
          }
        >
          <div className="campos">
            <div className="campo">
              <span className="campo-nombre">Plato</span>
              <Relacion
                recurso="productos"
                nombre="Plato"
                valor={plato}
                invalida={false}
                version={0}
                alElegir={setPlato}
              />
            </div>
            <div className="campo">
              <span className="campo-nombre">Local</span>
              <ListaDesplegable
                nombre="Local"
                valor={local}
                opciones={locales.map(({ id, nombre }) => ({ valor: id, nombre }))}
                alElegir={setElegido}
              />
            </div>
          </div>
        </PanelLateral>
      )}
    </>
  );
}
