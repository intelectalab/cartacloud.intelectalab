import { AA_TEXTO, contraste, corregir, mejorTinta } from './contraste';
import type { CampoDeColor, Marca } from './marca';

export interface Revision {
  campo: CampoDeColor;
  uso: string;
  razon: number;
  cumple: boolean;
  propuesta: string;
}

const BLANCO = '#ffffff';

export function revisarColores(colores: Marca['colores']): Revision[] {
  const revisar = (campo: CampoDeColor, uso: string, contra: string): Revision => {
    const razon = contraste(colores[campo], contra);
    return {
      campo,
      uso,
      razon,
      cumple: razon >= AA_TEXTO,
      propuesta: corregir(colores[campo], contra, AA_TEXTO),
    };
  };
  return [
    revisar('principal', 'Texto blanco sobre los botones', BLANCO),
    revisar('acento', 'Enlaces e iconos sobre las tarjetas', BLANCO),
    revisar('menu', 'Texto del menú lateral', mejorTinta(colores.menu)),
  ];
}
