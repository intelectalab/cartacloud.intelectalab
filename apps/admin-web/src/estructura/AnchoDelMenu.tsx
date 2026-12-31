import { ChevronLeft } from 'lucide-react';
import { useState } from 'react';
import { Globo } from '../componentes/Globo';

const CLAVE = 'cartacloud.menu';
const CONTRAIDO = 'contraido';

export function useMenuContraido() {
  const [contraido, setContraido] = useState(() => localStorage.getItem(CLAVE) === CONTRAIDO);
  const cambiarAncho = () => {
    localStorage.setItem(CLAVE, contraido ? 'abierto' : CONTRAIDO);
    setContraido(!contraido);
  };
  return { contraido, cambiarAncho };
}

export function AnchoDelMenu({
  contraido,
  alCambiar,
}: {
  contraido: boolean;
  alCambiar: () => void;
}) {
  const accion = contraido ? 'Expandir el menú' : 'Contraer el menú';
  return (
    <div className="menu-ancho">
      <Globo texto={accion}>
        <button type="button" aria-label={accion} aria-expanded={!contraido} onClick={alCambiar}>
          <ChevronLeft size={15} aria-hidden />
        </button>
      </Globo>
    </div>
  );
}
