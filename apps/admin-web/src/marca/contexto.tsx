import {
  createContext,
  useContext,
  useLayoutEffect,
  useMemo,
  useState,
  type ReactNode,
} from 'react';
import { MARCA_DE_FABRICA, type Marca, type Tema } from './marca';
import { menuEsOscuro, variablesDeMarca } from './variables';

interface Valor {
  marca: Marca;
  usarMarca: (marca: Marca) => void;
  tema: Tema;
  cambiarTema: () => void;
  logoDelMenu: string;
}

const CLAVE = 'cartacloud.tema';
const Contexto = createContext<Valor | null>(null);

export function useMarca(): Valor {
  const valor = useContext(Contexto);
  if (valor === null) throw new Error('Falta el proveedor de la marca');
  return valor;
}

export function ProveedorDeMarca({ children }: { children: ReactNode }) {
  const [marca, usarMarca] = useState(MARCA_DE_FABRICA);
  const [tema, setTema] = useState<Tema>(() =>
    localStorage.getItem(CLAVE) === 'oscuro' ? 'oscuro' : 'claro',
  );

  useLayoutEffect(() => {
    const raiz = document.documentElement;
    raiz.dataset['tema'] = tema;
    for (const [nombre, valor] of Object.entries(variablesDeMarca(marca, tema))) {
      raiz.style.setProperty(nombre, valor);
    }
    document.querySelector('link[rel="icon"]')?.setAttribute('href', marca.favicon);
  }, [marca, tema]);

  const valor = useMemo<Valor>(
    () => ({
      marca,
      usarMarca,
      tema,
      logoDelMenu: menuEsOscuro(marca, tema) ? marca.logoOscuro : marca.logoClaro,
      cambiarTema: () => {
        const nuevo = tema === 'claro' ? 'oscuro' : 'claro';
        localStorage.setItem(CLAVE, nuevo);
        setTema(nuevo);
      },
    }),
    [marca, tema],
  );
  return <Contexto value={valor}>{children}</Contexto>;
}
