export interface Enviado {
  codigo: string;
  seguimiento: string;
  dia: string;
}

const CLAVE = 'carta.pedidos';
const MAXIMO = 10;

export function pedidosEnviados(enlace: string, dia: string): Enviado[] {
  try {
    const guardado = JSON.parse(localStorage.getItem(`${CLAVE}.${enlace}`) ?? '[]') as Enviado[];
    return Array.isArray(guardado) ? guardado.filter((uno) => uno.dia === dia) : [];
  } catch {
    return [];
  }
}

export function recordarPedido(enlace: string, enviado: Enviado): void {
  const nuevos = [enviado, ...pedidosEnviados(enlace, enviado.dia)].slice(0, MAXIMO);
  localStorage.setItem(`${CLAVE}.${enlace}`, JSON.stringify(nuevos));
}
