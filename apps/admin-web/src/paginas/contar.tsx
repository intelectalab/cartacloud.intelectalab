import { Contador } from '../graficos/Contador';

export const contar = (
  valor: number | null | undefined,
  formato: (valor: number) => string = String,
) => (typeof valor === 'number' ? <Contador valor={valor} formato={formato} /> : null);
