import { Delete } from 'lucide-react';
import { useEffect, useEffectEvent } from 'react';

const TECLAS = ['1', '2', '3', '4', '5', '6', '7', '8', '9'];

export function Teclado({
  conPunto = false,
  alTeclear,
  alBorrar,
  alAceptar,
}: {
  conPunto?: boolean;
  alTeclear: (tecla: string) => void;
  alBorrar: () => void;
  alAceptar?: () => void;
}) {
  const alPresionar = useEffectEvent((evento: KeyboardEvent) => {
    const enCampo = evento.target instanceof HTMLInputElement;
    if (enCampo || evento.ctrlKey || evento.metaKey || evento.altKey) return;
    if (/^\d$/.test(evento.key)) alTeclear(evento.key);
    else if (conPunto && (evento.key === '.' || evento.key === ',')) alTeclear('.');
    else if (evento.key === 'Backspace') alBorrar();
    else if (evento.key === 'Enter' && alAceptar) {
      evento.preventDefault();
      alAceptar();
    }
  });
  useEffect(() => {
    const oyente = (evento: KeyboardEvent) => {
      alPresionar(evento);
    };
    window.addEventListener('keydown', oyente);
    return () => {
      window.removeEventListener('keydown', oyente);
    };
  }, []);
  const tecla = (valor: string) => (
    <button
      key={valor}
      type="button"
      className="tecla"
      onClick={() => {
        alTeclear(valor);
      }}
    >
      {valor}
    </button>
  );
  return (
    <div className="teclado">
      {TECLAS.map(tecla)}
      {conPunto ? tecla('.') : <span />}
      {tecla('0')}
      <button type="button" className="tecla" aria-label="Borrar" onClick={alBorrar}>
        <Delete size={24} aria-hidden />
      </button>
    </div>
  );
}
