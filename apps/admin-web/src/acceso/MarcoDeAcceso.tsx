import { Moon, Sun } from 'lucide-react';
import { useEffect, type ReactNode } from 'react';
import { Boton } from '../componentes/Boton';
import { useMarca } from '../marca/contexto';
import { Plato } from '../graficos/Plato';

export function MarcoDeAcceso({ titulo, children }: { titulo: string; children: ReactNode }) {
  const { marca, tema, cambiarTema } = useMarca();
  useEffect(() => {
    document.title = `${titulo} | ${marca.nombre}`;
  }, [titulo, marca.nombre]);
  return (
    <div className="acceso">
      <div className="acceso-escena" aria-hidden>
        <Plato />
      </div>
      <main className="acceso-lado">
        <div className="acceso-tema">
          <Boton
            icono={tema === 'claro' ? Moon : Sun}
            nombre={tema === 'claro' ? 'Usar tema oscuro' : 'Usar tema claro'}
            variante="tenue"
            onClick={cambiarTema}
          />
        </div>
        <div className="acceso-caja">
          <img src={tema === 'claro' ? marca.logoClaro : marca.logoOscuro} alt={marca.nombre} />
          <h1>{titulo}</h1>
          {children}
        </div>
      </main>
    </div>
  );
}
