import { Plus, X } from 'lucide-react';
import { Boton } from '../componentes/Boton';
import { ListaDesplegable } from '../componentes/ListaDesplegable';
import { useInsumos } from '../insumos/consultas';
import { EFECTO_VACIO, leerEfectos, type EfectoEscrito } from './compuestos';

const MAXIMO = 20;
const SENTIDOS = [
  { valor: 'suma', nombre: 'Suma' },
  { valor: 'quita', nombre: 'Quita' },
];

export function EditorDeEfectos({
  valor,
  alCambiar,
}: {
  valor: string;
  alCambiar: (valor: string) => void;
}) {
  const { consulta, activos } = useInsumos();
  const efectos = leerEfectos(valor);
  const cambiar = (lugar: number, cambio: Partial<EfectoEscrito>) => {
    alCambiar(JSON.stringify(efectos.map((uno, i) => (i === lugar ? { ...uno, ...cambio } : uno))));
  };
  return (
    <div className="lineas-escritas">
      {efectos.map(({ insumo, sentido, cantidad }, i) => {
        const lugar = String(i + 1);
        const elegido = activos.find(({ id }) => String(id) === insumo);
        return (
          <fieldset key={i} className="linea-escrita" aria-label={`Insumo ${lugar}`}>
            <div className="linea-insumo">
              <ListaDesplegable
                nombre={`Insumo ${lugar}`}
                valor={insumo === '' ? null : insumo}
                sinElegir="Elige un insumo"
                sinOpciones={consulta.tipo === 'cargando' ? 'Cargando' : 'Todavía no hay insumos'}
                opciones={activos.map((uno) => ({ valor: String(uno.id), nombre: uno.nombre }))}
                alElegir={(id) => {
                  cambiar(i, { insumo: id });
                }}
              />
              <Boton
                icono={X}
                nombre={`Quitar el insumo ${lugar}`}
                variante="tenue"
                onClick={() => {
                  const quedan = efectos.filter((_, otro) => otro !== i);
                  alCambiar(quedan.length === 0 ? '' : JSON.stringify(quedan));
                }}
              />
            </div>
            <div className="linea-datos">
              <ListaDesplegable
                nombre={`Suma o quita, insumo ${lugar}`}
                valor={sentido}
                opciones={SENTIDOS}
                alElegir={(nuevo) => {
                  cambiar(i, { sentido: nuevo === 'quita' ? 'quita' : 'suma' });
                }}
              />
              <div className="entrada">
                <input
                  type="text"
                  inputMode="decimal"
                  autoComplete="off"
                  aria-label={`Cantidad, insumo ${lugar}`}
                  value={cantidad}
                  onChange={(evento) => {
                    cambiar(i, { cantidad: evento.target.value });
                  }}
                />
                <span>{elegido?.unidad_consumo ?? ''}</span>
              </div>
            </div>
          </fieldset>
        );
      })}
      <Boton
        icono={Plus}
        motivo={efectos.length >= MAXIMO ? `Llegaste a ${String(MAXIMO)} insumos` : null}
        onClick={() => {
          alCambiar(JSON.stringify([...efectos, EFECTO_VACIO]));
        }}
      >
        Agregar insumo
      </Boton>
    </div>
  );
}
