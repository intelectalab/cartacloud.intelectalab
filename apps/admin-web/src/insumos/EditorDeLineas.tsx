import { Plus, X } from 'lucide-react';
import { Boton } from '../componentes/Boton';
import { ListaDesplegable } from '../componentes/ListaDesplegable';
import { lineaVacia, type CampoDeLinea, type Linea } from './lineas';
import type { Insumo } from './tipos';

export function EditorDeLineas({
  campos,
  lineas,
  insumos,
  cargando,
  agregar,
  error,
  alCambiar,
}: {
  campos: readonly CampoDeLinea[];
  lineas: readonly Linea[];
  insumos: readonly Insumo[];
  cargando: boolean;
  agregar: string;
  error: { linea: number; texto: string } | null;
  alCambiar: (lineas: Linea[]) => void;
}) {
  const cambiar = (lugar: number, clave: string, valor: string) => {
    alCambiar(lineas.map((linea, i) => (i === lugar ? { ...linea, [clave]: valor } : linea)));
  };
  return (
    <div className="lineas-escritas">
      {lineas.map((linea, i) => {
        const insumo = insumos.find(({ id }) => String(id) === linea['insumo_id']);
        const lugar = String(i + 1);
        const conError = error?.linea === i;
        return (
          <fieldset key={i} className="linea-escrita" aria-label={`Insumo ${lugar}`}>
            <div className="linea-insumo">
              <ListaDesplegable
                nombre={`Insumo ${lugar}`}
                valor={linea['insumo_id'] || null}
                sinElegir="Elige un insumo"
                sinOpciones={cargando ? 'Cargando' : 'Todavía no hay insumos'}
                invalida={conError && linea['insumo_id'] === ''}
                opciones={insumos.map(({ id, nombre }) => ({ valor: String(id), nombre }))}
                alElegir={(valor) => {
                  cambiar(i, 'insumo_id', valor);
                }}
              />
              <Boton
                icono={X}
                nombre={`Quitar el insumo ${lugar}`}
                variante="tenue"
                motivo={lineas.length === 1 ? 'Necesitas al menos uno' : null}
                onClick={() => {
                  alCambiar(lineas.filter((_, otro) => otro !== i));
                }}
              />
            </div>
            <div className="linea-datos">
              {campos.map(({ clave, etiqueta, unidad }) => (
                <label key={clave}>
                  <span>{etiqueta(insumo)}</span>
                  <div className="entrada">
                    <input
                      type="text"
                      inputMode="decimal"
                      autoComplete="off"
                      aria-label={`${etiqueta(insumo)}, insumo ${lugar}`}
                      value={linea[clave] ?? ''}
                      onChange={(evento) => {
                        cambiar(i, clave, evento.target.value);
                      }}
                    />
                    <span>{unidad(insumo)}</span>
                  </div>
                </label>
              ))}
            </div>
            {conError && (
              <p className="campo-error" role="alert">
                {error.texto}
              </p>
            )}
          </fieldset>
        );
      })}
      <Boton
        icono={Plus}
        motivo={lineas.length >= 100 ? 'Llegaste a 100 insumos' : null}
        onClick={() => {
          alCambiar([...lineas, lineaVacia(campos)]);
        }}
      >
        {agregar}
      </Boton>
    </div>
  );
}
