import { useState } from 'react';
import { clases, soles } from '../util';
import { Pantalla } from './Pantalla';

const MESAS = [
  { minutos: 0, consumo: 0 },
  { minutos: 22, consumo: 6400 },
  { minutos: 48, consumo: 18200 },
  { minutos: 0, consumo: 0 },
  { minutos: 65, consumo: 13800 },
  { minutos: 9, consumo: 10400 },
  { minutos: 31, consumo: 7600 },
  { minutos: 0, consumo: 0 },
];
const TERMINOS = ['Jugoso', 'A punto', 'Bien cocido'];

export function Salon() {
  const [elegida, setElegida] = useState(4);
  const [termino, setTermino] = useState<string | null>(null);
  const mesa = MESAS[elegida];
  return (
    <Pantalla titulo="Salón principal">
      <div className="mesas">
        {MESAS.map(({ consumo, minutos }, i) => (
          <button
            key={i}
            type="button"
            className={clases(
              'mesa',
              consumo > 0 && 'mesa-ocupada',
              i === elegida && 'mesa-elegida',
            )}
            aria-pressed={i === elegida}
            onClick={() => {
              setElegida(i);
              setTermino(null);
            }}
          >
            <b>{i + 1}</b>
            <small>{consumo === 0 ? 'Libre' : `${String(minutos)} min`}</small>
          </button>
        ))}
      </div>
      <div className="pregunta-termino">
        <div>
          <b>Mesa {elegida + 1}</b>
          <span>{soles((mesa?.consumo ?? 0) + (termino === null ? 0 : 5200))}</span>
        </div>
        <p>
          {termino === null ? 'Bife ancho: ¿qué término?' : `Bife ancho, ${termino.toLowerCase()}`}
        </p>
        <div className="terminos">
          {TERMINOS.map((nombre) => (
            <button
              key={nombre}
              type="button"
              aria-pressed={termino === nombre}
              onClick={() => {
                setTermino(nombre);
              }}
            >
              {nombre}
            </button>
          ))}
        </div>
      </div>
    </Pantalla>
  );
}

const CAJAS = [
  { nombre: 'Caja 1', serie: 'B001', inicio: 18412 },
  { nombre: 'Caja 2', serie: 'B002', inicio: 7215 },
];

export function Comprobantes() {
  const [emitidas, setEmitidas] = useState([0, 0]);
  return (
    <Pantalla titulo="Dos cajas a la vez">
      <div className="series">
        {CAJAS.map(({ nombre, serie, inicio }, i) => {
          const cuantas = emitidas[i] ?? 0;
          return (
            <div key={nombre}>
              <b>{nombre}</b>
              <ol>
                {[2, 1, 0].map((atras) => (
                  <li key={inicio + cuantas - atras}>
                    {serie}-{String(inicio + cuantas - atras).padStart(8, '0')}
                  </li>
                ))}
              </ol>
              <button
                type="button"
                onClick={() => {
                  setEmitidas(emitidas.map((valor, j) => (j === i ? valor + 1 : valor)));
                }}
              >
                Vender en {nombre.toLowerCase()}
              </button>
            </div>
          );
        })}
      </div>
      <p className="series-nota">Cada caja sigue su propia cuenta, con o sin internet.</p>
    </Pantalla>
  );
}

const MEDIDAS = {
  venta: { nombre: 'Venta', valores: [8624000, 7298000, 5411000] },
  ticket: { nombre: 'Ticket', valores: [3110, 3390, 2740] },
  personal: { nombre: 'Personal', valores: [182, 196, 224] },
} as const;
const LOCALES = ['Surco', 'San Borja', 'Lince'];
type Medida = keyof typeof MEDIDAS;

const mostrar = (medida: Medida, valor: number) =>
  medida === 'personal'
    ? `${String(Math.floor(valor / 10))}.${String(valor % 10)}%`
    : soles(valor, medida === 'ticket');

export function Cadena() {
  const [medida, setMedida] = useState<Medida>('venta');
  const { valores } = MEDIDAS[medida];
  const mayor = Math.max(...valores);
  return (
    <Pantalla titulo="Tus tres locales este mes">
      <div className="terminos">
        {(Object.keys(MEDIDAS) as Medida[]).map((clave) => (
          <button
            key={clave}
            type="button"
            aria-pressed={clave === medida}
            onClick={() => {
              setMedida(clave);
            }}
          >
            {MEDIDAS[clave].nombre}
          </button>
        ))}
      </div>
      <ul className="comparar">
        {LOCALES.map((local, i) => (
          <li key={local}>
            <span>
              {local}
              <b>{mostrar(medida, valores[i] ?? 0)}</b>
            </span>
            <i style={{ width: `${String(((valores[i] ?? 0) * 100) / mayor)}%` }} />
          </li>
        ))}
      </ul>
    </Pantalla>
  );
}

const HORAS = [
  { hora: 11, venta: 18000 },
  { hora: 12, venta: 62000 },
  { hora: 13, venta: 134000 },
  { hora: 14, venta: 118000 },
  { hora: 15, venta: 54000 },
  { hora: 16, venta: 30000 },
  { hora: 17, venta: 26000 },
  { hora: 18, venta: 41000 },
  { hora: 19, venta: 97000 },
  { hora: 20, venta: 162000 },
  { hora: 21, venta: 121000 },
  { hora: 22, venta: 63700 },
];
const PICO = Math.max(...HORAS.map(({ venta }) => venta));

export function Resumen() {
  const [elegida, setElegida] = useState<number | null>(null);
  const hora = HORAS.find((una) => una.hora === elegida);
  return (
    <Pantalla titulo="Hoy en todos tus locales">
      <div className="resumen-cifras">
        <div>
          <span>
            {hora === undefined
              ? 'Venta neta'
              : `De ${String(hora.hora)}:00 a ${String(hora.hora + 1)}:00`}
          </span>
          <b>{soles(hora?.venta ?? HORAS.reduce((suma, { venta }) => suma + venta, 0), false)}</b>
        </div>
        <div>
          <span>Insumos</span>
          <b>31.3%</b>
        </div>
        <div>
          <span>Personal</span>
          <b>18.3%</b>
        </div>
      </div>
      <div className="horas">
        {HORAS.map(({ hora: una, venta }) => (
          <button
            key={una}
            type="button"
            aria-label={`${String(una)}:00, ${soles(venta, false)}`}
            aria-pressed={una === elegida}
            className={clases(venta === PICO && 'hora-pico')}
            onPointerEnter={() => {
              setElegida(una);
            }}
            onPointerLeave={() => {
              setElegida(null);
            }}
            onFocus={() => {
              setElegida(una);
            }}
            onBlur={() => {
              setElegida(null);
            }}
          >
            <i style={{ height: `${String((venta * 100) / PICO)}%` }} />
            <small>{una % 3 === 2 ? una : ''}</small>
          </button>
        ))}
      </div>
    </Pantalla>
  );
}
