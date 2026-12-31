import { X } from 'lucide-react';
import { useEffect, useId, useRef, type ReactNode } from 'react';
import { clases } from '../util/clases';
import { Boton } from './Boton';

export function Hoja({
  titulo,
  ancha = false,
  alCerrar,
  children,
  pie,
}: {
  titulo: string;
  ancha?: boolean;
  alCerrar: () => void;
  children: ReactNode;
  pie?: ReactNode;
}) {
  const elemento = useRef<HTMLDialogElement>(null);
  const id = useId();
  useEffect(() => {
    const dialogo = elemento.current;
    dialogo?.showModal();
    return () => {
      dialogo?.close();
    };
  }, []);
  return (
    <dialog
      ref={elemento}
      className={clases('hoja', ancha && 'hoja-ancha')}
      aria-labelledby={id}
      onCancel={(evento) => {
        evento.preventDefault();
        alCerrar();
      }}
      onPointerDown={(evento) => {
        if (evento.target === elemento.current) alCerrar();
      }}
    >
      <div className="hoja-caja">
        <header className="hoja-cabeza">
          <h2 id={id}>{titulo}</h2>
          <Boton icono={X} nombre="Cerrar" variante="tenue" onClick={alCerrar} />
        </header>
        <div className="hoja-cuerpo">{children}</div>
        {pie !== undefined && <footer className="hoja-pie">{pie}</footer>}
      </div>
    </dialog>
  );
}
