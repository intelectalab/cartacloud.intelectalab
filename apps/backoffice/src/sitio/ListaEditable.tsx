import { Boton } from '@panel/componentes/Boton';
import { clases } from '@panel/util/clases';
import { ArrowDown, ArrowUp, ChevronDown, Plus, Trash2, type LucideIcon } from 'lucide-react';
import { useId, useState, type ReactNode } from 'react';

export function ListaEditable({
  titulo,
  uno,
  elementos,
  nombreDe,
  detalleDe,
  iconoDe,
  alAgregar,
  agregar,
  alCambiar,
  children,
}: {
  titulo?: string;
  uno: string;
  elementos: readonly unknown[];
  nombreDe: (elemento: unknown) => string;
  detalleDe?: (elemento: unknown) => string;
  iconoDe?: (elemento: unknown) => LucideIcon | undefined;
  alAgregar?: () => unknown;
  agregar?: (alElegir: (elemento: unknown) => void) => ReactNode;
  alCambiar: (elementos: unknown[]) => void;
  children: (elemento: unknown, alEditar: (elemento: unknown) => void) => ReactNode;
}) {
  const id = useId();
  const [abierto, setAbierto] = useState<number | null>(null);
  const mover = (de: number, a: number) => {
    const elemento = elementos[de];
    alCambiar(elementos.toSpliced(de, 1).toSpliced(a, 0, elemento));
    if (abierto === de) setAbierto(a);
    else if (abierto === a) setAbierto(de);
  };
  const quitar = (i: number) => {
    alCambiar(elementos.toSpliced(i, 1));
    setAbierto(abierto === null || abierto === i ? null : abierto > i ? abierto - 1 : abierto);
  };
  const poner = (elemento: unknown) => {
    alCambiar([...elementos, elemento]);
    setAbierto(elementos.length);
  };
  return (
    <div className="lista-editable">
      {titulo !== undefined && <h3>{titulo}</h3>}
      <ul>
        {elementos.map((elemento, i) => {
          const nombre = nombreDe(elemento) || `Sin título`;
          const detalle = detalleDe?.(elemento);
          const Icono = iconoDe?.(elemento);
          return (
            <li key={i} className={clases(abierto === i && 'abierto')}>
              <div className="editable-cabeza">
                <button
                  type="button"
                  aria-expanded={abierto === i}
                  aria-controls={`${id}-${String(i)}`}
                  onClick={() => {
                    setAbierto(abierto === i ? null : i);
                  }}
                >
                  <ChevronDown size={17} aria-hidden />
                  {Icono && <Icono size={18} aria-hidden />}
                  <span>
                    <b>{nombre}</b>
                    {detalle !== undefined && <small>{detalle}</small>}
                  </span>
                </button>
                <Boton
                  icono={ArrowUp}
                  nombre={`Subir ${nombre}`}
                  variante="tenue"
                  motivo={i === 0 ? 'Ya es el primero' : null}
                  onClick={() => {
                    mover(i, i - 1);
                  }}
                />
                <Boton
                  icono={ArrowDown}
                  nombre={`Bajar ${nombre}`}
                  variante="tenue"
                  motivo={i === elementos.length - 1 ? 'Ya es el último' : null}
                  onClick={() => {
                    mover(i, i + 1);
                  }}
                />
                <Boton
                  icono={Trash2}
                  nombre={`Quitar ${nombre}`}
                  variante="tenue"
                  onClick={() => {
                    quitar(i);
                  }}
                />
              </div>
              {abierto === i && (
                <div id={`${id}-${String(i)}`} className="editable-cuerpo">
                  {children(elemento, (nuevo) => {
                    alCambiar(elementos.with(i, nuevo));
                  })}
                </div>
              )}
            </li>
          );
        })}
      </ul>
      {agregar?.(poner)}
      {alAgregar && (
        <div>
          <Boton
            icono={Plus}
            onClick={() => {
              poner(alAgregar());
            }}
          >
            Agregar {uno}
          </Boton>
        </div>
      )}
    </div>
  );
}
