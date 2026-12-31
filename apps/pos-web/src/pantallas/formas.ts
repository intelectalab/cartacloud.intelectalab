import {
  Banknote,
  CreditCard,
  Gift,
  HandCoins,
  Landmark,
  Smartphone,
  type LucideIcon,
} from 'lucide-react';
import type { FormaDePago } from '../datos/tipos';

export const FORMAS: Record<FormaDePago, { nombre: string; icono: LucideIcon }> = {
  efectivo: { nombre: 'Efectivo', icono: Banknote },
  tarjeta: { nombre: 'Tarjeta', icono: CreditCard },
  yape: { nombre: 'Yape', icono: Smartphone },
  plin: { nombre: 'Plin', icono: Smartphone },
  transferencia: { nombre: 'Transferencia', icono: Landmark },
  tarjeta_regalo: { nombre: 'Tarjeta de regalo', icono: Gift },
  cortesia: { nombre: 'Cortesía', icono: HandCoins },
};

export const nombreDelComprobante = (tipo: string): string =>
  tipo === '01' ? 'Factura' : 'Boleta';

export const numeroDelComprobante = (serie: string, correlativo: number): string =>
  `${serie}-${String(correlativo).padStart(8, '0')}`;
