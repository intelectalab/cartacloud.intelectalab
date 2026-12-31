import { useRef, useState, type ReactNode } from 'react';
import { Flotante } from './Flotante';

export function Globo({
  texto,
  id,
  children,
}: {
  texto: string | undefined;
  id?: string | undefined;
  children: ReactNode;
}) {
  const ancla = useRef<HTMLSpanElement>(null);
  const [visible, setVisible] = useState(false);
  const mostrar = () => {
    setVisible(true);
  };
  const ocultar = () => {
    setVisible(false);
  };
  return (
    <span
      ref={ancla}
      className="ancla"
      onMouseEnter={mostrar}
      onMouseLeave={ocultar}
      onFocus={mostrar}
      onBlur={ocultar}
    >
      {children}
      {id !== undefined && (
        <span id={id} className="solo-lector">
          {texto}
        </span>
      )}
      {visible && texto !== undefined && (
        <Flotante ancla={ancla} alCerrar={ocultar} centrado>
          <div className="globo" aria-hidden>
            {texto}
          </div>
        </Flotante>
      )}
    </span>
  );
}
