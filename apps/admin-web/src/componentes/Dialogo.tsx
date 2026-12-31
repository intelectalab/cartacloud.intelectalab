import { TriangleAlert, X } from 'lucide-react';
import { useEffect, useId, useRef, type ReactNode } from 'react';
import { clases } from '../util/clases';
import { Boton } from './Boton';

interface Propiedades {
  titulo: string;
  forma: 'lateral' | 'centro';
  alCerrar: () => void;
  children: ReactNode;
  pie?: ReactNode;
}

function Dialogo({ titulo, forma, alCerrar, children, pie }: Propiedades) {
  const elemento = useRef<HTMLDialogElement>(null);
  const id = useId();
  useEffect(() => {
    const dialogo = elemento.current;
    dialogo?.showModal();
    const cuerpo = dialogo?.querySelector<HTMLElement>('.dialogo-cuerpo');
    (cuerpo?.querySelector<HTMLElement>('input:not([readonly]), textarea') ?? cuerpo)?.focus();
    return () => {
      dialogo?.close();
    };
  }, []);
  return (
    <dialog
      ref={elemento}
      className={clases('dialogo', `dialogo-${forma}`)}
      aria-labelledby={id}
      onCancel={(evento) => {
        if (evento.target !== elemento.current) return;
        evento.preventDefault();
        alCerrar();
      }}
      onPointerDown={(evento) => {
        if (evento.target === elemento.current) alCerrar();
      }}
    >
      <div className="dialogo-caja">
        <header className="dialogo-cabeza">
          <h2 id={id}>{titulo}</h2>
          <Boton icono={X} nombre="Cerrar" variante="tenue" onClick={alCerrar} />
        </header>
        <div className="dialogo-cuerpo" tabIndex={-1}>
          {children}
        </div>
        {pie !== undefined && <footer className="dialogo-pie">{pie}</footer>}
      </div>
    </dialog>
  );
}

export const PanelLateral = (propiedades: Omit<Propiedades, 'forma'>) => (
  <Dialogo {...propiedades} forma="lateral" />
);

export function Confirmacion({
  titulo,
  children,
  aceptar,
  motivo,
  peligro,
  alAceptar,
  alCancelar,
}: {
  titulo: string;
  children: ReactNode;
  aceptar: string;
  motivo?: string | null;
  peligro?: boolean;
  alAceptar: () => void;
  alCancelar: () => void;
}) {
  return (
    <Dialogo
      titulo={titulo}
      forma="centro"
      alCerrar={alCancelar}
      pie={
        <>
          <Boton onClick={alCancelar}>Cancelar</Boton>
          <Boton
            variante={peligro ? 'peligro' : 'principal'}
            motivo={motivo ?? null}
            onClick={alAceptar}
          >
            {aceptar}
          </Boton>
        </>
      }
    >
      <div className="confirmacion">
        <TriangleAlert size={22} aria-hidden />
        <div>{children}</div>
      </div>
    </Dialogo>
  );
}
