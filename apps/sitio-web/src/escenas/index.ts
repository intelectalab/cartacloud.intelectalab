import type { ComponentType } from 'react';
import { Caja } from './Caja';
import { Cadena, Comprobantes, Resumen, Salon } from './Otras';
import { Personal } from './Personal';
import { Receta } from './Receta';

export const DEMOSTRACIONES: Record<string, ComponentType> = {
  caja: Caja,
  receta: Receta,
  personal: Personal,
  salon: Salon,
  comprobantes: Comprobantes,
  cadena: Cadena,
  panel: Resumen,
};
