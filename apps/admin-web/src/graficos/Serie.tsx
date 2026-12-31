import { useState, type CSSProperties, type KeyboardEvent, type PointerEvent } from 'react';
import { clases } from '../util/clases';

export interface Punto {
  nombre: string;
  etiqueta: string;
  valor: number;
  texto: string;
  detalle?: string;
}

const ETIQUETAS = 7;
const variables = (valores: Record<string, string>) => valores as CSSProperties;

function Columnas({ puntos, mayor, activo }: Trazo) {
  const cima = puntos.findIndex(({ valor }) => valor === mayor);
  return (
    <div className="columnas">
      {puntos.map(({ nombre, valor }, i) => (
        <i
          key={nombre}
          className={clases(i === cima && 'cima', i === activo && 'activa')}
          style={variables({
            '--alto': `${((Math.max(0, valor) / mayor) * 100).toFixed(2)}%`,
            '--turno': String(i),
          })}
        />
      ))}
    </div>
  );
}

function Linea({ puntos, mayor, activo }: Trazo) {
  const x = (i: number) => ((i + 0.5) / puntos.length) * 100;
  const y = (valor: number) => 100 - (Math.max(0, valor) / mayor) * 100;
  const camino = puntos
    .map(({ valor }, i) => `${i === 0 ? 'M' : 'L'}${x(i).toFixed(2)} ${y(valor).toFixed(2)}`)
    .join('');
  const apuntado = activo === null ? undefined : puntos[activo];
  return (
    <>
      <svg className="linea" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden>
        <path
          className="linea-area"
          d={`${camino}L${x(puntos.length - 1).toFixed(2)} 100L${x(0).toFixed(2)} 100Z`}
        />
        <path className="linea-trazo" d={camino} pathLength={1} />
      </svg>
      {activo !== null && apuntado && (
        <>
          <i className="linea-guia" style={{ left: `${String(x(activo))}%` }} />
          <i
            className="linea-punto"
            style={{ left: `${String(x(activo))}%`, top: `${String(y(apuntado.valor))}%` }}
          />
        </>
      )}
    </>
  );
}

interface Trazo {
  puntos: readonly Punto[];
  mayor: number;
  activo: number | null;
}

export function Serie({
  nombre,
  puntos,
  forma,
}: {
  nombre: string;
  puntos: readonly Punto[];
  forma: 'columnas' | 'linea';
}) {
  const [activo, setActivo] = useState<number | null>(null);
  const mayor = Math.max(1, ...puntos.map(({ valor }) => valor));
  const cada = Math.ceil(puntos.length / ETIQUETAS);
  const apuntado = activo === null ? undefined : puntos[activo];
  const lugar = activo === null ? 0 : ((activo + 0.5) / puntos.length) * 100;

  const alMover = (evento: PointerEvent<HTMLDivElement>) => {
    const { left, width } = evento.currentTarget.getBoundingClientRect();
    const i = Math.floor(((evento.clientX - left) / width) * puntos.length);
    setActivo(Math.max(0, Math.min(puntos.length - 1, i)));
  };
  const alTeclear = (evento: KeyboardEvent) => {
    const paso = { ArrowRight: 1, ArrowLeft: -1 }[evento.key];
    if (paso === undefined) return;
    evento.preventDefault();
    setActivo(Math.max(0, Math.min(puntos.length - 1, (activo ?? -paso) + paso)));
  };
  const Trazo = forma === 'columnas' ? Columnas : Linea;

  return (
    <figure className={`serie serie-de-${forma}`}>
      <div
        className="serie-lienzo"
        role="group"
        tabIndex={0}
        aria-label={`${nombre}. Usa las flechas para recorrer el gráfico.`}
        onPointerMove={alMover}
        onPointerDown={alMover}
        onPointerLeave={() => {
          setActivo(null);
        }}
        onFocus={(evento) => {
          if (evento.currentTarget.matches(':focus-visible')) setActivo(0);
        }}
        onBlur={() => {
          setActivo(null);
        }}
        onKeyDown={alTeclear}
      >
        <Trazo puntos={puntos} mayor={mayor} activo={activo} />
        {apuntado && (
          <div
            className="serie-globo"
            role="status"
            style={{
              left: `${String(lugar)}%`,
              transform: `translateX(-${String(lugar)}%)`,
            }}
          >
            <span>{apuntado.nombre}</span>
            <strong>{apuntado.texto}</strong>
            {apuntado.detalle !== undefined && <span>{apuntado.detalle}</span>}
          </div>
        )}
      </div>
      <div className="serie-eje" aria-hidden>
        {puntos.map(({ nombre: clave, etiqueta }, i) => (
          <span key={clave} className={clases(i === activo && 'activa')}>
            {i % cada === 0 ? etiqueta : ''}
          </span>
        ))}
      </div>
      <table className="solo-lector">
        <caption>{nombre}</caption>
        <tbody>
          {puntos.map(({ nombre: clave, texto, detalle }) => (
            <tr key={clave}>
              <th scope="row">{clave}</th>
              <td>{detalle === undefined ? texto : `${texto}, ${detalle}`}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </figure>
  );
}
