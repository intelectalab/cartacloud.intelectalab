import { X } from 'lucide-react';
import { useEffect, useId, useRef, type ReactNode } from 'react';

export function Hoja({
  titulo,
  alCerrar,
  children,
  pie,
}: {
  titulo: string;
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
      className="hoja"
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
        <header>
          <h2 id={id}>{titulo}</h2>
          <button type="button" className="redondo" aria-label="Cerrar" onClick={alCerrar}>
            <X size={20} aria-hidden />
          </button>
        </header>
        <div className="hoja-cuerpo">{children}</div>
        {pie !== undefined && <footer>{pie}</footer>}
      </div>
    </dialog>
  );
}
