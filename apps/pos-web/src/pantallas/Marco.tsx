import { Moon, Sun } from 'lucide-react';
import type { ReactNode } from 'react';
import { Boton } from '../componentes/Boton';
import { Plato } from '../componentes/Plato';
import { useTema } from '../estado/aplicacion';
import logoClaro from '../imagenes/logo-claro.png';
import logoOscuro from '../imagenes/logo-oscuro.png';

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
          <img src={tema === 'claro' ? logoClaro : logoOscuro} alt="CartaCloud" />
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
