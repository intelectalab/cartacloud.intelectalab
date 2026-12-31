import { useMarca } from '@panel/marca/contexto';
import { marcaDesde } from '@panel/marca/desde';
import { MARCA_DE_FABRICA } from '@panel/marca/marca';
import { Moon, Sun } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import type { Lugar, Portal } from '../tipos';
import { Hoja } from './Hoja';

const LEGALES = [
  ['terminos', 'Términos'],
  ['privacidad', 'Privacidad'],
  ['cambios', 'Cambios y devoluciones'],
] as const;

function Legales({ legales }: { legales: Portal['legales'] }) {
  const [abierto, setAbierto] = useState<(typeof LEGALES)[number] | null>(null);
  return (
    <>
      {LEGALES.filter(([clave]) => legales[clave]).map((uno) => (
        <button
          key={uno[0]}
          type="button"
          onClick={() => {
            setAbierto(uno);
          }}
        >
          {uno[1]}
        </button>
      ))}
      {abierto && (
        <Hoja
          titulo={abierto[1]}
          alCerrar={() => {
            setAbierto(null);
          }}
        >
          <p className="texto-largo">{legales[abierto[0]]}</p>
        </Hoja>
      )}
    </>
  );
}

const PANEL = (import.meta.env['VITE_PANEL_URL'] as string | undefined) ?? 'http://localhost:5190';

export function Marco({
  lugar,
  placa,
  legales,
  accesoDesde,
  children,
}: {
  lugar: Lugar;
  placa?: ReactNode;
  legales?: Portal['legales'];
  accesoDesde?: string | undefined;
  children: ReactNode;
}) {
  const { marca, usarMarca, tema, cambiarTema } = useMarca();
  const huella = JSON.stringify([lugar.marca, lugar.empresa]);
  useEffect(() => {
    const [propia, empresa] = JSON.parse(huella) as [Lugar['marca'], string];
    const nueva = marcaDesde(propia, { ...MARCA_DE_FABRICA, nombre: empresa });
    usarMarca(nueva);
    document.title = nueva.nombre;
  }, [huella, usarMarca]);
  const conLogo = marca.logoOscuro !== MARCA_DE_FABRICA.logoOscuro;
  return (
    <div className="marco">
      <header className="cabecera">
        <div className="cabecera-fila">
          {conLogo ? (
            <img className="logo" src={marca.logoOscuro} alt={marca.nombre} />
          ) : (
            <p className="nombre">{marca.nombre}</p>
          )}
          <button
            type="button"
            className="redondo"
            aria-label={tema === 'claro' ? 'Usar colores oscuros' : 'Usar colores claros'}
            onClick={cambiarTema}
          >
            {tema === 'claro' ? <Moon size={18} aria-hidden /> : <Sun size={18} aria-hidden />}
          </button>
        </div>
        <div className="cabecera-fila">
          <div>
            <h1>{lugar.local.nombre}</h1>
            <p>{lugar.local.direccion}</p>
          </div>
          {placa}
        </div>
      </header>
      {children}
      {legales && (
        <footer className="pie">
          <Legales legales={legales} />
          {accesoDesde !== undefined && (
            <a href={`${PANEL}/ingresar?desde=${encodeURIComponent(accesoDesde)}`}>
              Acceso del personal
            </a>
          )}
        </footer>
      )}
    </div>
  );
}
