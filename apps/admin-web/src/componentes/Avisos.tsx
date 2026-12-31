import { CircleCheck, CircleX, X } from 'lucide-react';
import { createContext, useCallback, useContext, useState, type ReactNode } from 'react';
import { Boton } from './Boton';

interface Aviso {
  id: string;
  tipo: 'bien' | 'mal';
  texto: string;
}

type Avisar = (tipo: Aviso['tipo'], texto: string) => void;

const DURACION = 6000;
const Contexto = createContext<Avisar>(() => undefined);

export const useAvisar = (): Avisar => useContext(Contexto);

export function ProveedorDeAvisos({ children }: { children: ReactNode }) {
  const [avisos, setAvisos] = useState<Aviso[]>([]);
  const quitar = useCallback((id: string) => {
    setAvisos((actuales) => actuales.filter((aviso) => aviso.id !== id));
  }, []);
  const avisar = useCallback<Avisar>(
    (tipo, texto) => {
      const id = crypto.randomUUID();
      setAvisos((actuales) => [...actuales, { id, tipo, texto }]);
      setTimeout(() => {
        quitar(id);
      }, DURACION);
    },
    [quitar],
  );
  return (
    <Contexto value={avisar}>
      {children}
      <div className="avisos" role="status">
        {avisos.map(({ id, tipo, texto }) => (
          <div key={id} className={`aviso aviso-${tipo}`}>
            {tipo === 'bien' ? (
              <CircleCheck size={19} aria-hidden />
            ) : (
              <CircleX size={19} aria-hidden />
            )}
            <span>{texto}</span>
            <Boton
              icono={X}
              nombre="Cerrar aviso"
              variante="tenue"
              onClick={() => {
                quitar(id);
              }}
            />
          </div>
        ))}
      </div>
    </Contexto>
  );
}
