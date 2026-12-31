import { useEffect, useState } from 'react';

const DURACION = 900;

const sinMovimiento = () =>
  typeof window.matchMedia !== 'function' ||
  window.matchMedia('(prefers-reduced-motion: reduce)').matches;

export function Contador({
  valor,
  formato,
}: {
  valor: number;
  formato: (valor: number) => string;
}) {
  const [avance, setAvance] = useState(() => (sinMovimiento() ? 1 : 0));

  useEffect(() => {
    if (sinMovimiento()) return;
    let cuadro = 0;
    let inicio: number | null = null;
    const seguir = (ahora: number) => {
      inicio ??= ahora;
      const parte = Math.min(1, (ahora - inicio) / DURACION);
      setAvance(1 - (1 - parte) ** 4);
      if (parte < 1) cuadro = requestAnimationFrame(seguir);
    };
    cuadro = requestAnimationFrame(seguir);
    return () => {
      cancelAnimationFrame(cuadro);
    };
  }, [valor]);

  return (
    <span className="contador">
      <span aria-hidden>{formato(avance >= 1 ? valor : Math.round(valor * avance))}</span>
      <span className="solo-lector">{formato(valor)}</span>
    </span>
  );
}
