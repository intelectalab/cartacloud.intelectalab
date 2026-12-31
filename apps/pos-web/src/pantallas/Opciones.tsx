import { Check } from 'lucide-react';
import { Fragment, useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Campo } from '../componentes/Campo';
import { Cantidad } from '../componentes/Cantidad';
import { Hoja } from '../componentes/Hoja';
import { calcularCombo } from '@cartacloud/dominio-ts';
import { grupoCompleto, gruposDelProducto, type GrupoConOpciones } from '../dominio/carta';
import { puestosDelCombo } from '../dominio/combos';
import type { ComponenteDeCombo } from '../datos/tipos';
import type { EleccionDelCombo } from '../operaciones/combos';
import { GrupoDeOpciones } from './GrupoDeOpciones';
import type { PlatoDeCarta } from '../estado/calculos';
import { useFoto } from '../estado/contexto';
import { soles } from '../util/dinero';

interface EleccionAbierta {
  productoId: number;
  modificadores: number[];
}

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
    componentes?: EleccionDelCombo[],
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
  const [elecciones, setElecciones] = useState<Record<number, EleccionAbierta>>({});
  const gruposDe = (productoId: number) =>
    gruposDelProducto(
      productoId,
      carta.producto_modificador_grupo,
      carta.modificador_grupo,
      carta.modificador,
    );
  const preciosDe = (suyos: readonly GrupoConOpciones[], elegidas: readonly number[]) =>
    suyos
      .flatMap((grupo) => grupo.opciones)
      .filter(({ id }) => elegidas.includes(id))
      .map((opcion) => opcion.precioCent);
  const agotados = carta.agotado.map(({ productoId }) => productoId);
  const grupos = elegido ? gruposDe(elegido.producto.id) : [];
  const puestos =
    elegido?.producto.tipo === 'combo'
      ? puestosDelCombo(
          elegido.producto.id,
          carta.combo_componente,
          carta.combo_sustituto,
          carta.producto,
        )
      : [];
  const eleccionDe = ({ id, productoId }: ComponenteDeCombo): EleccionAbierta =>
    elecciones[id] ?? { productoId, modificadores: [] };
  const falta =
    grupos.find((grupo) => !grupoCompleto(grupo, opciones)) ??
    puestos
      .flatMap(({ componente }) => {
        const { productoId, modificadores } = eleccionDe(componente);
        return gruposDe(productoId).filter((grupo) => !grupoCompleto(grupo, modificadores));
      })
      .at(0);
  const sinStock = puestos
    .map(({ componente }) => eleccionDe(componente).productoId)
    .find((id) => agotados.includes(id));
  const baseCent = elegido?.precioCent ?? 0;
  const precioCent =
    puestos.length === 0
      ? preciosDe(grupos, opciones).reduce((suma, uno) => suma + uno, baseCent)
      : calcularCombo(
          baseCent,
          preciosDe(grupos, opciones),
          puestos.map(({ componente, opciones: posibles }) => {
            const { productoId, modificadores } = eleccionDe(componente);
            return {
              cantidadMil: componente.cantidadMil,
              recargoCent:
                posibles.find(({ producto }) => producto.id === productoId)?.recargoCent ?? 0,
              opcionesCent: preciosDe(gruposDe(productoId), modificadores),
            };
          }),
        ).precioUnitCent;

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
                  : sinStock === undefined
                    ? null
                    : `Se agotó ${carta.producto.find(({ id }) => id === sinStock)?.nombre ?? 'un plato'}. Cámbialo por otro.`
            }
            onClick={() => {
              if (!elegido) return;
              void alAgregar(
                elegido.producto.id,
                opciones,
                nota,
                cantidad,
                puestos.map(({ componente }) => ({
                  componenteId: componente.id,
                  ...eleccionDe(componente),
                })),
              );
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
        {puestos.map(({ componente, opciones: posibles }) => {
          const eleccion = eleccionDe(componente);
          const cambiar = (cambios: Partial<EleccionAbierta>) => {
            setElecciones({ ...elecciones, [componente.id]: { ...eleccion, ...cambios } });
          };
          return (
            <Fragment key={componente.id}>
              <fieldset className="grupo">
                <legend>
                  {posibles[0]?.producto.nombre ?? 'Plato del combo'}{' '}
                  {posibles.length > 1 && <small>Puedes cambiarlo</small>}
                </legend>
                {posibles.map(({ producto, recargoCent }) => (
                  <button
                    key={producto.id}
                    type="button"
                    className="opcion"
                    aria-pressed={producto.id === eleccion.productoId}
                    disabled={agotados.includes(producto.id)}
                    onClick={() => {
                      cambiar({ productoId: producto.id, modificadores: [] });
                    }}
                  >
                    <Check size={17} aria-hidden />
                    <span>
                      {componente.cantidadMil === 1000
                        ? producto.nombre
                        : `${String(componente.cantidadMil / 1000)} ${producto.nombre}`}
                    </span>
                    {agotados.includes(producto.id) ? (
                      <em>Agotado</em>
                    ) : (
                      recargoCent > 0 && <em>+ {soles(recargoCent)}</em>
                    )}
                  </button>
                ))}
              </fieldset>
              {gruposDe(eleccion.productoId).map((grupo) => (
                <GrupoDeOpciones
                  key={grupo.id}
                  grupo={grupo}
                  elegidas={eleccion.modificadores}
                  alCambiar={(modificadores) => {
                    cambiar({ modificadores });
                  }}
                />
              ))}
            </Fragment>
          );
        })}
        {grupos.map((grupo) => (
          <GrupoDeOpciones
            key={grupo.id}
            grupo={grupo}
            elegidas={opciones}
            alCambiar={setOpciones}
          />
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
