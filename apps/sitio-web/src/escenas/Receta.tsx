import { useId, useState } from 'react';
import { soles } from '../util';
import { Pantalla } from './Pantalla';

const GRAMOS = 260;
const PRECIO_SIN_IMPUESTO = 1900;
const RESTO = [
  { nombre: 'Papa amarilla', costo: 85 },
  { nombre: 'Ensalada y cremas', costo: 110 },
  { nombre: 'Aceite y empaque', costo: 61 },
];
const KILO_INICIAL = 981;

export function Receta() {
  const id = useId();
  const [kilo, setKilo] = useState(KILO_INICIAL);
  const pollo = Math.round((kilo * GRAMOS) / 1000);
  const costo = pollo + RESTO.reduce((suma, insumo) => suma + insumo.costo, 0);
  const deja = PRECIO_SIN_IMPUESTO - costo;
  return (
    <Pantalla titulo="1/4 de pollo con papas">
      <div className="plato-costo">
        <div
          className="dona"
          style={{ ['--parte' as string]: `${String((costo * 100) / PRECIO_SIN_IMPUESTO)}%` }}
        >
          <span>
            Te deja
            <b>{soles(deja)}</b>
          </span>
        </div>
        <ul className="insumos">
          <li className="insumo-movil">
            Pollo, {GRAMOS} g<b>{soles(pollo)}</b>
          </li>
          {RESTO.map(({ nombre, costo: valor }) => (
            <li key={nombre}>
              {nombre}
              <b>{soles(valor)}</b>
            </li>
          ))}
          <li className="insumo-total">
            Costo<b>{soles(costo)}</b>
          </li>
        </ul>
      </div>
      <div className="deslizador">
        <label htmlFor={id}>
          ¿Y si cambia el kilo de pollo?<b>{soles(kilo)}</b>
        </label>
        <input
          id={id}
          type="range"
          min={700}
          max={1900}
          step={10}
          value={kilo}
          style={{ ['--avance' as string]: `${String(((kilo - 700) * 100) / 1200)}%` }}
          onChange={(evento) => {
            setKilo(Number(evento.target.value));
          }}
        />
      </div>
    </Pantalla>
  );
}
