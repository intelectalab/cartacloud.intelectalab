import { CircleCheck, CircleX, Info, type LucideIcon } from 'lucide-react';
import { useCallback, useState, type ReactNode } from 'react';
import { ContextoDeAvisos, type Avisar, type TipoDeAviso } from './avisar';

const DURACION_MS = 5000;
const ICONOS: Record<TipoDeAviso, LucideIcon> = { bien: CircleCheck, mal: CircleX, nota: Info };

interface Aviso {
  id: string;
  tipo: TipoDeAviso;
  texto: string;
}

export function ProveedorDeAvisos({ children }: { children: ReactNode }) {
  const [aviso, setAviso] = useState<Aviso | null>(null);
  const avisar = useCallback<Avisar>((tipo, texto) => {
    const id = crypto.randomUUID();
    setAviso({ id, tipo, texto });
    setTimeout(() => {
      setAviso((actual) => (actual?.id === id ? null : actual));
    }, DURACION_MS);
  }, []);
  const Icono = aviso && ICONOS[aviso.tipo];
  return (
    <ContextoDeAvisos value={avisar}>
      {children}
      <div
        className="avisos"
        role="status"
        popover="manual"
        ref={(caja) => {
          if (caja === null || typeof caja.showPopover !== 'function') return;
          if (caja.matches(':popover-open')) caja.hidePopover();
          if (aviso) caja.showPopover();
        }}
      >
        {aviso && Icono && (
          <button
            key={aviso.id}
            type="button"
            className={`aviso aviso-${aviso.tipo}`}
            onClick={() => {
              setAviso(null);
            }}
          >
            <Icono size={20} aria-hidden />
            <span>{aviso.texto}</span>
          </button>
        )}
      </div>
    </ContextoDeAvisos>
  );
}
