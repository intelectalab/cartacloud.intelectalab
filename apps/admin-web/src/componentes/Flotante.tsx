import {
  useEffect,
  useEffectEvent,
  useLayoutEffect,
  useRef,
  type ReactNode,
  type RefObject,
} from 'react';

const SEPARACION = 6;
const MARGEN = 8;

interface Propiedades {
  ancla: RefObject<HTMLElement | null>;
  alCerrar: () => void;
  centrado?: boolean;
  mismoAncho?: boolean;
  children: ReactNode;
}

export function Flotante({ ancla, alCerrar, centrado, mismoAncho, children }: Propiedades) {
  const caja = useRef<HTMLDivElement>(null);

  const ubicar = useEffectEvent(() => {
    const [elemento, contenido] = [ancla.current, caja.current];
    if (!elemento || !contenido) return;
    const borde = elemento.getBoundingClientRect();
    if (mismoAncho) contenido.style.minWidth = `${String(borde.width)}px`;
    const { offsetWidth: ancho, offsetHeight: alto } = contenido;
    const debajo = borde.bottom + SEPARACION;
    const cabeDebajo = debajo + alto + MARGEN <= window.innerHeight;
    const arriba = Math.max(MARGEN, borde.top - SEPARACION - alto);
    const izquierda = centrado ? borde.left + (borde.width - ancho) / 2 : borde.left;
    const limite = window.innerWidth - ancho - MARGEN;
    contenido.style.top = `${String(cabeDebajo ? debajo : arriba)}px`;
    contenido.style.left = `${String(Math.max(MARGEN, Math.min(izquierda, limite)))}px`;
  });
  const cerrarSiEsFuera = useEffectEvent((evento: Event) => {
    const objetivo = evento.target as Node;
    if (!caja.current?.contains(objetivo) && !ancla.current?.contains(objetivo)) alCerrar();
  });
  const cerrarConEscape = useEffectEvent((evento: KeyboardEvent) => {
    if (evento.key !== 'Escape') return;
    evento.preventDefault();
    evento.stopPropagation();
    alCerrar();
  });

  useLayoutEffect(() => {
    const contenido = caja.current;
    contenido?.showPopover();
    ubicar();
    contenido?.querySelector<HTMLElement>('[data-foco]')?.focus();
  }, []);

  useLayoutEffect(() => {
    ubicar();
  });

  useEffect(() => {
    const alMover = (evento: Event) => {
      if (!caja.current?.contains(evento.target as Node)) ubicar();
    };
    const alPresionar = (evento: Event) => {
      cerrarSiEsFuera(evento);
    };
    const alTeclear = (evento: KeyboardEvent) => {
      cerrarConEscape(evento);
    };
    document.addEventListener('pointerdown', alPresionar);
    document.addEventListener('keydown', alTeclear, true);
    window.addEventListener('scroll', alMover, true);
    window.addEventListener('resize', alMover);
    return () => {
      document.removeEventListener('pointerdown', alPresionar);
      document.removeEventListener('keydown', alTeclear, true);
      window.removeEventListener('scroll', alMover, true);
      window.removeEventListener('resize', alMover);
    };
  }, []);

  return (
    <div ref={caja} popover="manual" className="flotante">
      {children}
    </div>
  );
}
