export const clases = (...nombres: (string | false | null | undefined)[]): string =>
  nombres.filter(Boolean).join(' ');
