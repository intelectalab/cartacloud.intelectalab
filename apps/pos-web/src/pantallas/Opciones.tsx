import { Check } from 'lucide-react';
import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Campo } from '../componentes/Campo';
import { Cantidad } from '../componentes/Cantidad';
import { Hoja } from '../componentes/Hoja';
import { grupoCompleto, gruposDelProducto, type GrupoConOpciones } from '../dominio/carta';
import type { PlatoDeCarta } from '../estado/calculos';
import { useFoto } from '../estado/contexto';
import { soles } from '../util/dinero';

const reglaDe = ({ minimo, maximo }: GrupoConOpciones): string => {
  if (minimo === 0) return maximo === 1 ? 'Opcional' : `Hasta ${String(maximo)}`;
  return minimo === maximo ? `Elige ${String(minimo)}` : `De ${String(minimo)} a ${String(maximo)}`;
};

export function Opciones({
  plato,
  alAgregar,
  alCerrar,
}: {
  plato: PlatoDeCarta;
  alAgregar: (
    productoId: number,
    modificadores: number[],
    nota: string,
    cantidad: number,
  ) => Promise<void>;
  alCerrar: () => void;
}) {
  const { carta } = useFoto();
  const { presentaciones } = plato;
  const [elegido, setElegido] = useState<PlatoDeCarta | null>(
    presentaciones.length === 0 ? plato : null,
  );
  const [opciones, setOpciones] = useState<number[]>([]);
  const [nota, setNota] = useState('');
  const [cantidad, setCantidad] = useState(1);
  const grupos = elegido
    ? gruposDelProducto(
        elegido.producto.id,
        carta.producto_modificador_grupo,
        carta.modificador_grupo,
        carta.modificador,
      )
    : [];
  const falta = grupos.find((grupo) => !grupoCompleto(grupo, opciones));
  const precioCent =
    (elegido?.precioCent ?? 0) +
    grupos
      .flatMap((grupo) => grupo.opciones)
      .filter(({ id }) => opciones.includes(id))
      .reduce((suma, opcion) => suma + opcion.precioCent, 0);

  const marcar = (grupo: GrupoConOpciones, id: number) => {
    const delGrupo = grupo.opciones.map((opcion) => opcion.id);
    if (opciones.includes(id)) setOpciones(opciones.filter((otra) => otra !== id));
    else if (grupo.maximo === 1) {
      setOpciones([...opciones.filter((otra) => !delGrupo.includes(otra)), id]);
    } else if (opciones.filter((otra) => delGrupo.includes(otra)).length < grupo.maximo) {
      setOpciones([...opciones, id]);
    }
  };

  return (
    <Hoja
      titulo={plato.producto.nombre}
      alCerrar={alCerrar}
      pie={
        <>
          <Cantidad nombre="porciones" valor={cantidad} minimo={1} alCambiar={setCantidad} />
          <Boton
            variante="principal"
            grande
            ancho
            motivo={
              elegido === null
                ? 'Elige una presentación'
                : falta
                  ? `Falta elegir: ${falta.nombre}`
                  : null
            }
            onClick={() => {
              if (elegido) void alAgregar(elegido.producto.id, opciones, nota, cantidad);
            }}
          >
            Agregar {soles(precioCent * cantidad)}
          </Boton>
        </>
      }
    >
      <div className="formulario">
        {presentaciones.length > 0 && (
          <fieldset className="grupo">
            <legend>
              Presentación <small>Elige 1</small>
            </legend>
            {presentaciones.map((una) => (
              <button
                key={una.producto.id}
                type="button"
                className="opcion"
                aria-pressed={una === elegido}
                disabled={una.agotado}
                onClick={() => {
                  setElegido(una);
                  setOpciones([]);
                }}
              >
                <Check size={17} aria-hidden />
                <span>{una.producto.nombre}</span>
                <em>{una.agotado ? 'Agotado' : soles(una.precioCent ?? 0)}</em>
              </button>
            ))}
          </fieldset>
        )}
        {grupos.map((grupo) => (
          <fieldset key={grupo.id} className="grupo">
            <legend>
              {grupo.nombre} <small>{reglaDe(grupo)}</small>
            </legend>
            {grupo.opciones.map((opcion) => (
              <button
                key={opcion.id}
                type="button"
                className="opcion"
                aria-pressed={opciones.includes(opcion.id)}
                onClick={() => {
                  marcar(grupo, opcion.id);
                }}
              >
                <Check size={17} aria-hidden />
                <span>{opcion.nombre}</span>
                {opcion.precioCent > 0 && <em>+ {soles(opcion.precioCent)}</em>}
              </button>
            ))}
          </fieldset>
        ))}
        <Campo
          nombre="Nota para la cocina"
          valor={nota}
          alCambiar={setNota}
          ejemplo="Sin cebolla"
        />
      </div>
    </Hoja>
  );
}
