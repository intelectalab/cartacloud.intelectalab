import { Plus, X } from 'lucide-react';
import { Boton } from '../componentes/Boton';
import { ListaDesplegable } from '../componentes/ListaDesplegable';
import { useTodo } from '../recursos/useTodo';
import { COMPONENTE_VACIO, leerComponentes, type ComponenteEscrito } from './compuestos';

const MAXIMO = 20;

export function EditorDeComponentes({
  id,
  valor,
  alCambiar,
}: {
  id: string;
  valor: string;
  alCambiar: (valor: string) => void;
}) {
  const consulta = useTodo('productos');
  const platos = (consulta.tipo === 'lista' ? consulta.datos : []).filter(
    (plato) => plato['tipo'] !== 'combo',
  );
  const componentes = leerComponentes(valor);
  const cambiar = (lugar: number, cambio: Partial<ComponenteEscrito>) => {
    alCambiar(
      JSON.stringify(componentes.map((uno, i) => (i === lugar ? { ...uno, ...cambio } : uno))),
    );
  };
  const elegirPlato = (
    nombre: string,
    actual: string,
    alElegir: (plato: string) => void,
    primero?: string,
  ) => (
    <ListaDesplegable
      {...(primero === undefined ? {} : { id: primero })}
      nombre={nombre}
      valor={actual === '' ? null : actual}
      sinElegir="Elige un plato"
      sinOpciones={consulta.tipo === 'cargando' ? 'Cargando' : 'Todavía no hay platos'}
      opciones={platos
        .filter((plato) => plato['activo'] === true || String(plato.id) === actual)
        .map((plato) => ({ valor: String(plato.id), nombre: String(plato['nombre']) }))}
      alElegir={alElegir}
    />
  );
  return (
    <div className="lineas-escritas">
      {componentes.map(({ plato, cantidad, cambios }, i) => {
        const lugar = String(i + 1);
        return (
          <fieldset key={i} className="linea-escrita" aria-label={`Plato ${lugar}`}>
            <div className="linea-plato">
              {elegirPlato(
                `Plato ${lugar}`,
                plato,
                (elegido) => {
                  cambiar(i, { plato: elegido });
                },
                i === 0 ? id : undefined,
              )}
              <div className="entrada">
                <input
                  type="text"
                  inputMode="numeric"
                  autoComplete="off"
                  aria-label={`Cantidad del plato ${lugar}`}
                  value={cantidad}
                  onChange={(evento) => {
                    cambiar(i, { cantidad: evento.target.value });
                  }}
                />
                <span>und.</span>
              </div>
              <Boton
                icono={X}
                nombre={`Quitar el plato ${lugar}`}
                variante="tenue"
                motivo={componentes.length === 1 ? 'Necesitas al menos uno' : null}
                onClick={() => {
                  alCambiar(JSON.stringify(componentes.filter((_, otro) => otro !== i)));
                }}
              />
            </div>
            {cambios.map((cambio, j) => {
              const cual = `${String(j + 1)} del plato ${lugar}`;
              const conCambio = (nuevo: Partial<typeof cambio>) => {
                cambiar(i, {
                  cambios: cambios.map((uno, otro) => (otro === j ? { ...uno, ...nuevo } : uno)),
                });
              };
              return (
                <div key={j} className="linea-plato linea-cambio">
                  {elegirPlato(`Cambio ${cual}`, cambio.plato, (elegido) => {
                    conCambio({ plato: elegido });
                  })}
                  <div className="entrada">
                    <input
                      type="text"
                      inputMode="decimal"
                      autoComplete="off"
                      placeholder="0.00"
                      aria-label={`Recargo del cambio ${cual}`}
                      value={cambio.recargo}
                      onChange={(evento) => {
                        conCambio({ recargo: evento.target.value });
                      }}
                    />
                    <span>soles</span>
                  </div>
                  <Boton
                    icono={X}
                    nombre={`Quitar el cambio ${cual}`}
                    variante="tenue"
                    onClick={() => {
                      cambiar(i, { cambios: cambios.filter((_, otro) => otro !== j) });
                    }}
                  />
                </div>
              );
            })}
            <Boton
              icono={Plus}
              variante="tenue"
              nombre={`Permitir un cambio en el plato ${lugar}`}
              motivo={cambios.length >= MAXIMO ? `Llegaste a ${String(MAXIMO)} cambios` : null}
              onClick={() => {
                cambiar(i, { cambios: [...cambios, { plato: '', recargo: '' }] });
              }}
            >
              Permitir un cambio
            </Boton>
          </fieldset>
        );
      })}
      <Boton
        icono={Plus}
        motivo={componentes.length >= MAXIMO ? `Llegaste a ${String(MAXIMO)} platos` : null}
        onClick={() => {
          alCambiar(JSON.stringify([...componentes, COMPONENTE_VACIO]));
        }}
      >
        Agregar plato
      </Boton>
    </div>
  );
}
