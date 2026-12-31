import { Moon, Sun } from 'lucide-react';
import type { ReactNode } from 'react';
import { Boton } from '../componentes/Boton';
import { Plato } from '../componentes/Plato';
import { useMarca, useTema } from '../estado/aplicacion';

export function Marco({
  titulo,
  detalle,
  children,
}: {
  titulo: string;
  detalle?: ReactNode;
  children: ReactNode;
}) {
  const [tema, cambiarTema] = useTema();
  const marca = useMarca();
  const logo = tema === 'claro' ? marca.logoClaro : marca.logoOscuro;
  return (
    <div className="marco">
      <div className="marco-escena" aria-hidden>
        <Plato />
      </div>
      <main className="marco-lado">
        <div className="marco-tema">
          <Boton
            icono={tema === 'claro' ? Moon : Sun}
            nombre={tema === 'claro' ? 'Usar tema oscuro' : 'Usar tema claro'}
            variante="tenue"
            onClick={cambiarTema}
          />
        </div>
        <div className="marco-caja">
          <img src={logo} alt={marca.nombre} />
          <div>
            <h1>{titulo}</h1>
            {detalle !== undefined && <p className="tenue">{detalle}</p>}
          </div>
          {children}
        </div>
      </main>
    </div>
  );
}
