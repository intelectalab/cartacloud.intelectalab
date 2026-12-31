const TILDES = /[\u0300-\u0302\u0304-\u036f]/g;
const DIERESIS_Y_VIRGULILLA = /[\u0303\u0308]/g;

function normalizarConEnie(texto: string): string {
  return texto
    .normalize('NFD')
    .replace(/(n)\u0303/gi, '\u00f1')
    .replace(TILDES, '')
    .replace(DIERESIS_Y_VIRGULILLA, '')
    .toLowerCase()
    .replace(/\s+/g, ' ')
    .trim();
}

export function normalizar(texto: string): string {
  return normalizarConEnie(texto).replaceAll('\u00f1', 'n');
}

export function contiene(texto: string, busqueda: string): boolean {
  const conEnie = normalizarConEnie(texto);
  const sinEnie = normalizar(texto);
  return normalizarConEnie(busqueda)
    .split(' ')
    .every((palabra) => (palabra.includes('\u00f1') ? conEnie : sinEnie).includes(palabra));
}
