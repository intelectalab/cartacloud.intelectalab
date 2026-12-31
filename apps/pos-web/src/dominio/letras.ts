const HASTA_VEINTINUEVE =
  'CERO UNO DOS TRES CUATRO CINCO SEIS SIETE OCHO NUEVE DIEZ ONCE DOCE TRECE CATORCE QUINCE DIECISÉIS DIECISIETE DIECIOCHO DIECINUEVE VEINTE VEINTIUNO VEINTIDÓS VEINTITRÉS VEINTICUATRO VEINTICINCO VEINTISÉIS VEINTISIETE VEINTIOCHO VEINTINUEVE'.split(
    ' ',
  );
const DECENAS = '- - - TREINTA CUARENTA CINCUENTA SESENTA SETENTA OCHENTA NOVENTA'.split(' ');
const CENTENAS =
  '- CIENTO DOSCIENTOS TRESCIENTOS CUATROCIENTOS QUINIENTOS SEISCIENTOS SETECIENTOS OCHOCIENTOS NOVECIENTOS'.split(
    ' ',
  );
const MIL = 1000;
const MILLON = 1_000_000;
const CENTIMOS = 100;

const juntar = (...partes: string[]): string => partes.filter((parte) => parte !== '').join(' ');
const resto = (numero: number): string => (numero === 0 ? '' : enPalabras(numero));
const acortarUno = (texto: string): string =>
  texto.replace(/VEINTIUNO$/, 'VEINTIÚN').replace(/UNO$/, 'UN');

function enPalabras(numero: number): string {
  if (numero < 30) return HASTA_VEINTINUEVE[numero] ?? '';
  if (numero < 100) {
    const unidad = numero % 10;
    const decena = DECENAS[Math.floor(numero / 10)] ?? '';
    return unidad === 0 ? decena : `${decena} Y ${resto(unidad)}`;
  }
  if (numero === 100) return 'CIEN';
  if (numero < MIL) {
    return juntar(CENTENAS[Math.floor(numero / 100)] ?? '', resto(numero % 100));
  }
  if (numero < MILLON) {
    const miles = Math.floor(numero / MIL);
    return juntar(miles === 1 ? '' : acortarUno(enPalabras(miles)), 'MIL', resto(numero % MIL));
  }
  const millones = Math.floor(numero / MILLON);
  return juntar(
    acortarUno(enPalabras(millones)),
    millones === 1 ? 'MILLÓN' : 'MILLONES',
    resto(numero % MILLON),
  );
}

export const montoEnLetras = (cent: number): string =>
  `SON: ${enPalabras(Math.floor(cent / CENTIMOS))} CON ${String(cent % CENTIMOS).padStart(2, '0')}/100 SOLES`;
