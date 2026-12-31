import { Minus, Plus } from 'lucide-react';
import { useState } from 'react';
import { clases, soles } from '../util';
import { Pantalla } from './Pantalla';

const DIAS = ['Viernes', 'Sábado', 'Domingo'];
const EQUIPO = [
  { nombre: 'Marisol', puesto: 'Caja', hora: 850, semana: 24, horas: [8, 10, 10] },
  { nombre: 'Luis', puesto: 'Mozo', hora: 780, semana: 24, horas: [10, 10, 8] },
  { nombre: 'Ana', puesto: 'Moza', hora: 780, semana: 24, horas: [10, 10, 8] },
  { nombre: 'Carlos', puesto: 'Parrilla', hora: 1100, semana: 30, horas: [10, 12, 10] },
  { nombre: 'Elena', puesto: 'Cocina', hora: 920, semana: 24, horas: [10, 12, 8] },
];
const VENTA = 1340000;
const META = 190;
const TOPE = 300;
const HORAS_MAXIMAS = 14;

export function Personal() {
  const [horas, setHoras] = useState(() => EQUIPO.map((persona) => persona.horas));
  const costo = EQUIPO.reduce(
    (suma, { hora, semana }, i) =>
      suma + hora * (semana + (horas[i] ?? []).reduce((total, parte) => total + parte, 0)),
    0,
  );
  const milesimas = Math.round((costo * 1000) / VENTA);
  const pasado = milesimas > META;
  const cambiar = (persona: number, dia: number, paso: number) => {
    setHoras((antes) =>
      antes.map((fila, i) =>
        i === persona
          ? fila.map((valor, j) =>
              j === dia ? Math.min(HORAS_MAXIMAS, Math.max(0, valor + paso)) : valor,
            )
          : fila,
      ),
    );
  };
  return (
    <Pantalla titulo="Horario de la semana">
      <div className="horario">
        <div className="horario-dias" aria-hidden>
          <span />
          {DIAS.map((dia) => (
            <span key={dia}>{dia}</span>
          ))}
        </div>
        {EQUIPO.map(({ nombre, puesto }, i) => (
          <div key={nombre} className="horario-fila">
            <span>
              <b>{nombre}</b>
              <small>{puesto}</small>
            </span>
            {DIAS.map((dia, j) => (
              <span key={dia} className="contador">
                <button
                  type="button"
                  aria-label={`Quitar una hora a ${nombre} el ${dia.toLowerCase()}`}
                  onClick={() => {
                    cambiar(i, j, -1);
                  }}
                >
                  <Minus size={13} aria-hidden />
                </button>
                <b>{horas[i]?.[j]}</b>
                <button
                  type="button"
                  aria-label={`Dar una hora a ${nombre} el ${dia.toLowerCase()}`}
                  onClick={() => {
                    cambiar(i, j, 1);
                  }}
                >
                  <Plus size={13} aria-hidden />
                </button>
              </span>
            ))}
          </div>
        ))}
      </div>
      <div className={clases('medidor', pasado && 'medidor-pasado')} aria-live="polite">
        <div>
          <b>
            {Math.floor(milesimas / 10)}.{milesimas % 10}%
          </b>
          <span>
            {pasado ? 'Te pasaste de tu meta' : 'Dentro de tu meta'} de {META / 10}%
          </span>
          <small>{soles(costo, false)} en la semana</small>
        </div>
        <div className="medidor-riel" aria-hidden>
          <i style={{ width: `${String(Math.min(100, (milesimas * 100) / TOPE))}%` }} />
          <em style={{ left: `${String((META * 100) / TOPE)}%` }} />
        </div>
      </div>
    </Pantalla>
  );
}
