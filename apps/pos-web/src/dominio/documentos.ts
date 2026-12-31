import type { ClienteDelComprobante, TipoDeComprobante } from '../datos/tipos';
import type { CodigoDeError } from '../datos/error-del-pos';

const FORMATO_RUC = /^(10|15|16|17|20)\d{9}$/;
const PESOS_RUC = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

export function esRuc(numero: string): boolean {
  if (!FORMATO_RUC.test(numero)) return false;
  const suma = PESOS_RUC.reduce((total, peso, i) => total + peso * Number(numero[i]), 0);
  return (11 - (suma % 11)) % 10 === Number(numero[10]);
}

export const esDni = (numero: string): boolean => /^\d{8}$/.test(numero);

export function problemaDelCliente(
  tipo: TipoDeComprobante,
  cliente: ClienteDelComprobante | null,
  exigeDocumento: boolean,
): CodigoDeError | null {
  if (cliente === null) {
    if (tipo === '01') return 'falta_cliente';
    return exigeDocumento ? 'exige_documento' : null;
  }
  if (tipo === '01' && cliente.tipoDoc !== '6') return 'documento_invalido';
  const valido = cliente.tipoDoc === '6' ? esRuc(cliente.numDoc) : esDni(cliente.numDoc);
  if (!valido) return 'documento_invalido';
  return tipo === '01' && cliente.nombre.trim() === '' ? 'falta_cliente' : null;
}
