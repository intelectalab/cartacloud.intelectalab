import { useEffect, useRef, useState, type DragEvent, type PointerEvent } from 'react';

const UMBRAL = 6;
const ESPERA_AL_TOCAR = 280;
const BORDE = 56;
const PASO = 14;
const HOLGURA = 96;

interface Gesto {
  terminar: () => void;
}

const cercaDe = ({ left, right, top, bottom }: DOMRect, x: number, y: number) =>
  x >= left && x <= right && y >= top - HOLGURA && y <= bottom + HOLGURA;

function columnaEn(tablero: HTMLElement, x: number, y: number): string | null {
  const caja = tablero.getBoundingClientRect();
  if (!cercaDe(caja, x, y)) return null;
  const columnas = [...tablero.querySelectorAll<HTMLElement>('[data-columna]')];
  const encontrada = columnas.find((columna) => {
    const { left, right } = columna.getBoundingClientRect();
    return x >= left && x <= right;
  });
  return encontrada?.dataset['columna'] ?? null;
}

function copiaDe(tarjeta: HTMLElement): HTMLElement {
  const copia = tarjeta.cloneNode(true) as HTMLElement;
  const { left, top, width } = tarjeta.getBoundingClientRect();
  copia.classList.add('arrastrada');
  copia.setAttribute('aria-hidden', 'true');
  copia.inert = true;
  Object.assign(copia.style, {
    left: `${String(left)}px`,
    top: `${String(top)}px`,
    width: `${String(width)}px`,
  });
  document.body.append(copia);
  return copia;
}

export function useArrastre<T>(alSoltar: (elemento: T, destino: string) => void) {
  const [llevado, setLlevado] = useState<{ elemento: T; origen: string } | null>(null);
  const [sobre, setSobre] = useState<string | null>(null);
  const gesto = useRef<Gesto | null>(null);

  useEffect(
    () => () => {
      gesto.current?.terminar();
    },
    [],
  );

  const empezar = (evento: PointerEvent<HTMLElement>, elemento: T, origen: string) => {
    const tarjeta = evento.currentTarget;
    const tablero = tarjeta.closest<HTMLElement>('[data-tablero]');
    if (
      gesto.current !== null ||
      tablero === null ||
      evento.button !== 0 ||
      (evento.target as Element).closest('button') !== null
    ) {
      return;
    }
    const alTocar = evento.pointerType === 'touch';
    const { pointerId, clientX: x0, clientY: y0 } = evento;
    let x = x0;
    let y = y0;
    let copia: HTMLElement | null = null;
    let cuadro = 0;
    let destino: string | null = null;

    const ubicar = () => {
      if (copia === null) return;
      copia.style.transform = `translate(${String(x - x0)}px, ${String(y - y0)}px) rotate(1.5deg)`;
      const nuevo = columnaEn(tablero, x, y);
      if (nuevo === destino) return;
      destino = nuevo;
      setSobre(nuevo);
    };
    const desplazar = () => {
      const { left, right } = tablero.getBoundingClientRect();
      if (x < left + BORDE) tablero.scrollLeft -= PASO;
      else if (x > right - BORDE) tablero.scrollLeft += PASO;
      ubicar();
      cuadro = requestAnimationFrame(desplazar);
    };
    const levantar = () => {
      copia = copiaDe(tarjeta);
      document.documentElement.classList.add('arrastrando');
      setLlevado({ elemento, origen });
      ubicar();
      cuadro = requestAnimationFrame(desplazar);
    };
    const espera = alTocar ? setTimeout(levantar, ESPERA_AL_TOCAR) : undefined;

    const mover = (movido: globalThis.PointerEvent) => {
      if (movido.pointerId !== pointerId) return;
      x = movido.clientX;
      y = movido.clientY;
      if (copia !== null) ubicar();
      else if (Math.hypot(x - x0, y - y0) > UMBRAL) {
        if (alTocar) terminar();
        else levantar();
      }
    };
    const soltar = (suelto: globalThis.PointerEvent) => {
      if (suelto.pointerId !== pointerId) return;
      const llegada = copia === null ? null : destino;
      if (copia !== null) {
        const omitir = (clic: MouseEvent) => {
          clic.preventDefault();
          clic.stopPropagation();
        };
        window.addEventListener('click', omitir, { capture: true, once: true });
        setTimeout(() => {
          window.removeEventListener('click', omitir, { capture: true });
        });
      }
      terminar();
      if (llegada !== null && llegada !== origen) alSoltar(elemento, llegada);
    };
    const cancelar = (cancelado: globalThis.PointerEvent) => {
      if (cancelado.pointerId === pointerId) terminar();
    };
    const teclear = (tecla: KeyboardEvent) => {
      if (tecla.key === 'Escape' && copia !== null) terminar();
    };
    const frenar = (toque: TouchEvent) => {
      if (copia !== null) toque.preventDefault();
    };
    const sinMenu = (menu: Event) => {
      if (alTocar) menu.preventDefault();
    };

    const terminar = () => {
      clearTimeout(espera);
      cancelAnimationFrame(cuadro);
      copia?.remove();
      copia = null;
      document.documentElement.classList.remove('arrastrando');
      window.removeEventListener('pointermove', mover);
      window.removeEventListener('pointerup', soltar);
      window.removeEventListener('pointercancel', cancelar);
      window.removeEventListener('keydown', teclear);
      window.removeEventListener('touchmove', frenar);
      window.removeEventListener('contextmenu', sinMenu);
      gesto.current = null;
      setLlevado(null);
      setSobre(null);
    };
    window.addEventListener('pointermove', mover);
    window.addEventListener('pointerup', soltar);
    window.addEventListener('pointercancel', cancelar);
    window.addEventListener('keydown', teclear);
    window.addEventListener('touchmove', frenar, { passive: false });
    window.addEventListener('contextmenu', sinMenu);
    gesto.current = { terminar };
  };

  return {
    llevado: llevado?.elemento ?? null,
    tablero: { 'data-tablero': '' },
    columna: (id: string) => ({
      'data-columna': id,
      'data-recibe': llevado !== null && sobre === id && llevado.origen !== id ? '' : undefined,
    }),
    tarjeta: (elemento: T, origen: string) => ({
      'data-llevada': llevado?.elemento === elemento ? '' : undefined,
      onPointerDown: (evento: PointerEvent<HTMLElement>) => {
        empezar(evento, elemento, origen);
      },
      onDragStart: (evento: DragEvent<HTMLElement>) => {
        evento.preventDefault();
      },
    }),
  };
}
