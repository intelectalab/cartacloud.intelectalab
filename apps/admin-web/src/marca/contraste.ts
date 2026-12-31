export const AA_TEXTO = 4.5;
export const AA_ELEMENTO = 3;

const BLANCO = '#ffffff';
const NEGRO = '#000000';
const TINTA = '#1e2936';
const FORMATO = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/i;

type Componentes = [number, number, number];

export function esColor(valor: string): boolean {
  return FORMATO.test(valor.trim());
}

export function normalizarColor(valor: string): string {
  const [, cifras = '000000'] = FORMATO.exec(valor.trim()) ?? [];
  const completo = cifras.length === 3 ? cifras.replace(/./g, '$&$&') : cifras;
  return `#${completo.toLowerCase()}`;
}

export function componentes(color: string): Componentes {
  const entero = Number.parseInt(normalizarColor(color).slice(1), 16);
  return [(entero >> 16) & 255, (entero >> 8) & 255, entero & 255];
}

export function desdeComponentes(partes: Componentes): string {
  return `#${partes.map((parte) => Math.round(parte).toString(16).padStart(2, '0')).join('')}`;
}

export function luminancia(color: string): number {
  const [r, g, b] = componentes(color).map((parte) => {
    const canal = parte / 255;
    return canal <= 0.04045 ? canal / 12.92 : ((canal + 0.055) / 1.055) ** 2.4;
  }) as Componentes;
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

export function contraste(uno: string, otro: string): number {
  const [oscuro, claro] = [luminancia(uno), luminancia(otro)].sort((a, b) => a - b) as [
    number,
    number,
  ];
  return (claro + 0.05) / (oscuro + 0.05);
}

export function mezclar(color: string, con: string, parte: number): string {
  const destino = componentes(con);
  return desdeComponentes(
    componentes(color).map(
      (valor, i) => valor + ((destino[i] ?? 0) - valor) * parte,
    ) as Componentes,
  );
}

function menorMezcla(cumple: (parte: number) => boolean): number {
  const PASOS = 256;
  let [desde, hasta] = [0, PASOS];
  while (desde < hasta) {
    const medio = Math.floor((desde + hasta) / 2);
    if (cumple(medio / PASOS)) hasta = medio;
    else desde = medio + 1;
  }
  return desde / PASOS;
}

export function corregir(color: string, fondo: string, minimo: number): string {
  if (contraste(color, fondo) >= minimo) return normalizarColor(color);
  const opciones = [BLANCO, NEGRO]
    .filter((destino) => contraste(destino, fondo) >= minimo)
    .map((destino) => ({
      destino,
      parte: menorMezcla((parte) => {
        const mezcla = mezclar(color, destino, parte);
        const direccion = Math.sign(luminancia(destino) - luminancia(fondo));
        const lado = Math.sign(luminancia(mezcla) - luminancia(fondo));
        return lado === direccion && contraste(mezcla, fondo) >= minimo;
      }),
    }))
    .sort((a, b) => a.parte - b.parte);
  const mejor = opciones[0];
  return mejor ? mezclar(color, mejor.destino, mejor.parte) : mejorTinta(fondo);
}

export function mejorTinta(fondo: string): string {
  return [BLANCO, TINTA].find((tinta) => contraste(tinta, fondo) >= AA_TEXTO) ?? NEGRO;
}
