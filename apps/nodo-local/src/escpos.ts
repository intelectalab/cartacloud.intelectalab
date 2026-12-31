const CP850 = new Map(
  Object.entries({
    á: 0xa0,
    é: 0x82,
    í: 0xa1,
    ó: 0xa2,
    ú: 0xa3,
    ñ: 0xa4,
    Ñ: 0xa5,
    ü: 0x81,
    Ü: 0x9a,
    '¿': 0xa8,
    '¡': 0xad,
    '°': 0xf8,
    º: 0xa7,
    ª: 0xa6,
    Á: 0xb5,
    É: 0x90,
    Í: 0xd6,
    Ó: 0xe0,
    Ú: 0xe9,
    à: 0x85,
    è: 0x8a,
    ì: 0x8d,
    ò: 0x95,
    ù: 0x97,
    â: 0x83,
    ê: 0x88,
    ô: 0x93,
    ç: 0x87,
    Ç: 0x80,
    '×': 0x9e,
    '½': 0xab,
  }),
);
const PRIMERO_VISIBLE = 0x20;
const ULTIMO_VISIBLE = 0x7e;
const DUDA = 0x3f;

export const COLUMNAS = { 58: 32, 80: 48 } as const;
export const ABRIR_CAJON = Buffer.from([0x1b, 0x70, 0, 25, 250]);

export function codificar(texto: string): number[] {
  return Array.from(
    texto
      .normalize('NFC')
      .replace(/[–—]/g, '-')
      .replace(/[“”]/g, '"')
      .replace(/[‘’]/g, "'")
      .replace(/\s/g, ' '),
  ).flatMap((letra) => {
    const codigo = letra.codePointAt(0) ?? 0;
    if (codigo >= PRIMERO_VISIBLE && codigo <= ULTIMO_VISIBLE) return [codigo];
    if (codigo < PRIMERO_VISIBLE || codigo === ULTIMO_VISIBLE + 1) return [];
    const base = letra.normalize('NFD').codePointAt(0) ?? 0;
    return [CP850.get(letra) ?? (base >= PRIMERO_VISIBLE && base <= ULTIMO_VISIBLE ? base : DUDA)];
  });
}

export function partir(texto: string, ancho: number): string[] {
  const renglones: string[] = [];
  let actual = '';
  for (const palabra of texto.split(/\s+/).filter((parte) => parte !== '')) {
    let resto = palabra;
    if (actual !== '' && actual.length + 1 + resto.length > ancho) {
      renglones.push(actual);
      actual = '';
    }
    while (resto.length > ancho) {
      renglones.push(resto.slice(0, ancho));
      resto = resto.slice(ancho);
    }
    actual = actual === '' ? resto : `${actual} ${resto}`;
  }
  return actual === '' && renglones.length > 0 ? renglones : [...renglones, actual];
}

export interface Estilo {
  tamano?: 'normal' | 'alto' | 'grande';
  negrita?: boolean;
  centrado?: boolean;
  sangria?: number;
}
const TAMANOS = { normal: 0x00, alto: 0x01, grande: 0x11 } as const;

export class Papel {
  columnas: number;
  #bytes: number[] = [0x1b, 0x40, 0x1b, 0x74, 2];

  constructor(anchoMm: 58 | 80) {
    this.columnas = COLUMNAS[anchoMm];
  }

  #renglon(texto: string, { tamano = 'normal', negrita = false, centrado = false }: Estilo): void {
    this.#bytes.push(
      0x1d,
      0x21,
      TAMANOS[tamano],
      0x1b,
      0x45,
      negrita ? 1 : 0,
      0x1b,
      0x61,
      centrado ? 1 : 0,
      ...codificar(texto),
      0x0a,
    );
  }

  texto(texto: string, estilo: Estilo = {}): this {
    const { sangria = 0 } = estilo;
    const ancho = (estilo.tamano === 'grande' ? this.columnas / 2 : this.columnas) - sangria;
    for (const renglon of partir(texto, ancho))
      this.#renglon(' '.repeat(sangria) + renglon, estilo);
    return this;
  }

  columna(izquierda: string, derecha: string, estilo: Estilo = {}): this {
    const ancho = estilo.tamano === 'grande' ? this.columnas / 2 : this.columnas;
    const renglones = partir(izquierda, ancho - derecha.length - 1);
    renglones.forEach((renglon, i) => {
      const final = i === renglones.length - 1 ? derecha.padStart(ancho - renglon.length) : '';
      this.#renglon(renglon + final, estilo);
    });
    return this;
  }

  separador(): this {
    this.#renglon('-'.repeat(this.columnas), {});
    return this;
  }

  salto(): this {
    this.#renglon('', {});
    return this;
  }

  qr(contenido: string): this {
    const datos = [...Buffer.from(contenido, 'utf8')];
    const largo = datos.length + 3;
    const orden = (...bytes: number[]) => this.#bytes.push(0x1d, 0x28, 0x6b, ...bytes);
    this.#bytes.push(0x1b, 0x61, 1);
    orden(4, 0, 0x31, 0x41, 0x32, 0);
    orden(3, 0, 0x31, 0x43, 5);
    orden(3, 0, 0x31, 0x45, 0x31);
    orden(largo & 0xff, largo >> 8, 0x31, 0x50, 0x30, ...datos);
    orden(3, 0, 0x31, 0x51, 0x30);
    this.#bytes.push(0x0a);
    return this;
  }

  cajon(): this {
    this.#bytes.push(...ABRIR_CAJON);
    return this;
  }

  cortar(): Buffer {
    return Buffer.from([...this.#bytes, 0x1d, 0x56, 0x42, 3]);
  }
}
