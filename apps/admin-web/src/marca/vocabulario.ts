import type { Trato } from './marca';

const PALABRAS: Record<Trato, { singular: string; plural: string; genero: 'm' | 'f' }> = {
  cliente: { singular: 'cliente', plural: 'clientes', genero: 'm' },
  comensal: { singular: 'comensal', plural: 'comensales', genero: 'm' },
};

const ARTICULOS = {
  m: { el: 'el', los: 'los', un: 'un', al: 'al', del: 'del' },
  f: { el: 'la', los: 'las', un: 'una', al: 'a la', del: 'de la' },
};

const mayuscula = (texto: string) => texto.charAt(0).toUpperCase() + texto.slice(1);

export function conVocabulario(texto: string, trato: Trato): string {
  const { singular, plural, genero } = PALABRAS[trato];
  return texto.replace(
    /\{(?:(el|los|un|al|del) )?(clientes?)\}/gi,
    (_todo, articulo: string | undefined, palabra: string) => {
      const nombre = palabra.toLowerCase() === 'clientes' ? plural : singular;
      if (articulo === undefined) return /^C/.test(palabra) ? mayuscula(nombre) : nombre;
      const elegido = ARTICULOS[genero][articulo.toLowerCase() as keyof (typeof ARTICULOS)['m']];
      return `${/^[A-Z]/.test(articulo) ? mayuscula(elegido) : elegido} ${nombre}`;
    },
  );
}
