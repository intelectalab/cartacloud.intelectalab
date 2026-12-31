import { useRef, useState, type CSSProperties } from 'react';
import { Flotante } from '../componentes/Flotante';

export interface Barra {
  nombre: string;
  valor: number;
  texto: string;
  detalle: string;
}

function Fila({ barra, maximo, turno }: { barra: Barra; maximo: number; turno: number }) {
  const ancla = useRef<HTMLSpanElement>(null);
  const [visible, setVisible] = useState(false);
  const ocultar = () => {
    setVisible(false);
  };
  const mostrar = () => {
    setVisible(true);
  };
  return (
    <li
      tabIndex={0}
      onMouseEnter={mostrar}
      onMouseLeave={ocultar}
      onFocus={mostrar}
      onBlur={ocultar}
    >
      <span className="barras-nombre">{barra.nombre}</span>
      <span className="barras-valor">{barra.texto}</span>
      <span className="barras-riel" ref={ancla}>
        <i
          style={
            {
              '--turno': String(turno),
              width: `${String(maximo > 0 ? (barra.valor / maximo) * 100 : 0)}%`,
            } as CSSProperties
          }
        />
      </span>
      {visible && (
        <Flotante ancla={ancla} alCerrar={ocultar} centrado>
          <div className="globo">{barra.detalle}</div>
        </Flotante>
      )}
    </li>
  );
}

export function Barras({ nombre, barras }: { nombre: string; barras: readonly Barra[] }) {
  const maximo = Math.max(0, ...barras.map(({ valor }) => valor));
  return (
    <ul className="barras" aria-label={nombre}>
      {barras.map((barra, i) => (
        <Fila key={`${barra.nombre} ${String(i)}`} barra={barra} maximo={maximo} turno={i} />
      ))}
    </ul>
  );
}
