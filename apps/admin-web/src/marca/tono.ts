import { componentes, desdeComponentes } from './contraste';

export interface Tono {
  tono: number;
  intensidad: number;
  claridad: number;
}

export function aTono(color: string): Tono {
  const [r, g, b] = componentes(color).map((parte) => parte / 255) as [number, number, number];
  const [mayor, menor] = [Math.max(r, g, b), Math.min(r, g, b)];
  const claridad = (mayor + menor) / 2;
  const rango = mayor - menor;
  if (rango === 0) return { tono: 0, intensidad: 0, claridad: Math.round(claridad * 100) };
  const intensidad = rango / (1 - Math.abs(2 * claridad - 1));
  const sector =
    mayor === r
      ? ((g - b) / rango + 6) % 6
      : mayor === g
        ? (b - r) / rango + 2
        : (r - g) / rango + 4;
  return {
    tono: Math.round(sector * 60),
    intensidad: Math.round(intensidad * 100),
    claridad: Math.round(claridad * 100),
  };
}

export function desdeTono({ tono, intensidad, claridad }: Tono): string {
  const luz = claridad / 100;
  const amplitud = (intensidad / 100) * Math.min(luz, 1 - luz);
  const canal = (n: number) => {
    const posicion = (n + tono / 30) % 12;
    return 255 * (luz - amplitud * Math.max(-1, Math.min(posicion - 3, 9 - posicion, 1)));
  };
  return desdeComponentes([canal(0), canal(8), canal(4)]);
}
