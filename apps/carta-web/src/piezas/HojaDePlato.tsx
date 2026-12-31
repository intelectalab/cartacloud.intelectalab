import { clases } from '@panel/util/clases';
import { soles } from '@panel/util/formato';
import { Check } from 'lucide-react';
import { useState } from 'react';
import { alternarOpcion, grupoIncompleto, MAXIMO_POR_LINEA, precioDe, type Linea } from '../pedido';
import type { Grupo, Plato } from '../tipos';
import { Campo } from './Campo';
import { Cantidad } from './Cantidad';
import { Hoja } from './Hoja';

const reglaDe = ({ minimo, maximo }: Grupo): string => {
  if (minimo === 0) return maximo === 1 ? 'Opcional' : `Hasta ${String(maximo)}`;
  if (minimo === maximo) return minimo === 1 ? 'Elige 1' : `Elige ${String(minimo)}`;
  return `Elige de ${String(minimo)} a ${String(maximo)}`;
};

export const Alergenos = ({ alergenos }: { alergenos: string[] | null }) => {
  if (alergenos === null) return <p className="alergenos">Alérgenos: consulta con el personal.</p>;
  return (
    <p className="alergenos">
      {alergenos.length === 0
        ? 'Sin alérgenos registrados. Si tienes alergias, consulta con el personal.'
        : `Contiene ${alergenos.join(', ').toLowerCase()}.`}
    </p>
  );
};

export function HojaDePlato({
  plato,
  variantes,
  alCerrar,
  alAgregar,
}: {
  plato: Plato;
  variantes: readonly Plato[];
  alCerrar: () => void;
  alAgregar: ((linea: Linea) => void) | null;
}) {
  const [variante, setVariante] = useState<Plato | null>(null);
  const [elegidas, setElegidas] = useState<number[]>([]);
  const [cantidad, setCantidad] = useState(1);
  const [nota, setNota] = useState('');
  const elegido = variante ?? (plato.precio_cent === null ? null : plato);
  const falta = elegido ? grupoIncompleto(elegido, elegidas) : undefined;
  const opciones = plato.precio_cent === null ? variantes : [plato, ...variantes];
  const motivo =
    elegido === null
      ? 'Elige una presentación'
      : falta
        ? `Elige ${falta.nombre.toLowerCase()}`
        : null;
  return (
    <Hoja
      titulo={plato.nombre}
      alCerrar={alCerrar}
      pie={
        alAgregar && (
          <>
            <Cantidad
              valor={cantidad}
              minimo={1}
              maximo={MAXIMO_POR_LINEA}
              de={plato.nombre}
              alCambiar={setCantidad}
            />
            <button
              type="button"
              className="accion"
              disabled={motivo !== null}
              onClick={() => {
                if (elegido === null) return;
                alAgregar({
                  producto_id: elegido.id,
                  cantidad,
                  opciones: elegidas,
                  nota: nota.trim(),
                });
              }}
            >
              {motivo ?? `Agregar ${soles(elegido ? precioDe(elegido, elegidas) * cantidad : 0)}`}
            </button>
          </>
        )
      }
    >
      {plato.foto_url !== null && <img className="foto-grande" src={plato.foto_url} alt="" />}
      {plato.descripcion !== null && <p>{plato.descripcion}</p>}
      {variantes.length > 0 && (
        <fieldset className="opciones">
          <legend>Presentación</legend>
          {opciones.map((una) => (
            <label key={una.id} className={clases('opcion', elegido?.id === una.id && 'elegida')}>
              <input
                type="radio"
                name="presentacion"
                checked={elegido?.id === una.id}
                onChange={() => {
                  setVariante(una);
                  setElegidas([]);
                }}
              />
              <span>{una.nombre}</span>
              <span>{soles(una.precio_cent ?? 0)}</span>
            </label>
          ))}
        </fieldset>
      )}
      {elegido?.grupos.map((grupo) => (
        <fieldset key={grupo.id} className="opciones">
          <legend>
            {grupo.nombre} <span>{reglaDe(grupo)}</span>
          </legend>
          {grupo.opciones.map((opcion) => {
            const puesta = elegidas.includes(opcion.id);
            return (
              <label key={opcion.id} className={clases('opcion', puesta && 'elegida')}>
                <input
                  type={grupo.maximo === 1 && grupo.minimo === 1 ? 'radio' : 'checkbox'}
                  name={`grupo-${String(grupo.id)}`}
                  checked={puesta}
                  onChange={() => {
                    setElegidas(alternarOpcion(grupo, opcion.id, elegidas));
                  }}
                />
                <span>{opcion.nombre}</span>
                {opcion.precio_cent > 0 && <span>+ {soles(opcion.precio_cent)}</span>}
                {puesta && <Check size={18} aria-hidden />}
              </label>
            );
          })}
        </fieldset>
      ))}
      <Alergenos alergenos={(elegido ?? plato).alergenos} />
      {alAgregar && (
        <Campo
          nombre="Indicaciones para la cocina"
          valor={nota}
          alCambiar={setNota}
          maximo={140}
          opcional
        />
      )}
    </Hoja>
  );
}
