const plano = (texto: string): string =>
  texto
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase();

export const contieneTexto = (texto: string, buscado: string): boolean =>
  plano(texto).includes(plano(buscado.trim()));
