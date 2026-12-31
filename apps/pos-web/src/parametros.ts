import type { BaseDeRecargo } from '@cartacloud/dominio-ts';

export interface Parametros {
  modificadorEnComprobante: 'sumado' | 'linea_aparte';
  recargoSobre: BaseDeRecargo;
  boletaExigeDocumentoDesdeCent: number | null;
  descripcionAlDividirPorMonto: string;
  desfaseQueAvisaMs: number;
  desfaseQueBloqueaMs: number;
  fallosDePinPermitidos: number;
  bloqueoDePinMs: number;
}

export const PARAMETROS: Parametros = {
  modificadorEnComprobante: 'sumado',
  recargoSobre: 'sin_igv',
  boletaExigeDocumentoDesdeCent: null,
  descripcionAlDividirPorMonto: 'Consumo',
  desfaseQueAvisaMs: 2 * 60_000,
  desfaseQueBloqueaMs: 10 * 60_000,
  fallosDePinPermitidos: 5,
  bloqueoDePinMs: 5 * 60_000,
};
