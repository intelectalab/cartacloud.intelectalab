import { Info } from 'lucide-react';
import { useRef, useState, type ReactNode } from 'react';
import { Flotante } from './Flotante';

export function Informacion({ sobre, children }: { sobre: string; children: ReactNode }) {
  const ancla = useRef<HTMLButtonElement>(null);
  const [abierta, setAbierta] = useState(false);
  return (
    <>
      <button
        ref={ancla}
        type="button"
        className="informacion"
        aria-label={`Qué significa ${sobre}`}
        aria-expanded={abierta}
        onClick={() => {
          setAbierta(!abierta);
        }}
      >
        <Info size={15} aria-hidden />
      </button>
      {abierta && (
        <Flotante
          ancla={ancla}
          centrado
          alCerrar={() => {
            setAbierta(false);
          }}
        >
          <div className="nota-flotante" role="note">
            {children}
          </div>
        </Flotante>
      )}
    </>
  );
}
