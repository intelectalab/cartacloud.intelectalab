import { Check, Copy } from 'lucide-react';
import { useRef, useState } from 'react';
import { useAvisar } from './Avisos';
import { Boton } from './Boton';

export function ParaCopiar({ nombre, texto }: { nombre: string; texto: string }) {
  const campo = useRef<HTMLInputElement>(null);
  const avisar = useAvisar();
  const [copiado, setCopiado] = useState(false);
  const copiar = async () => {
    campo.current?.select();
    try {
      await navigator.clipboard.writeText(texto);
      setCopiado(true);
    } catch {
      avisar('mal', 'No pudimos copiarlo. Ya está seleccionado: cópialo con tu teclado.');
    }
  };
  return (
    <div className="para-copiar">
      <input
        ref={campo}
        type="text"
        readOnly
        aria-label={nombre}
        value={texto}
        onFocus={(evento) => {
          evento.target.select();
        }}
      />
      <Boton
        icono={copiado ? Check : Copy}
        variante="principal"
        onClick={() => {
          void copiar();
        }}
      >
        {copiado ? 'Copiado' : 'Copiar'}
      </Boton>
    </div>
  );
}
