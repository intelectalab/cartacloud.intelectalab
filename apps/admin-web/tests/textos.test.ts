import { parseSync } from 'vite';
import { describe, expect, it } from 'vitest';
import { tieneTextoInterno } from './textoVisible';

const FUENTES = import.meta.glob<string>('../src/**/*.{ts,tsx}', {
  query: '?raw',
  import: 'default',
  eager: true,
});

function frasesDe(ruta: string, codigo: string): string[] {
  const { program } = parseSync(ruta, codigo);
  const frases: string[] = [];
  const recorrer = (nodo: unknown) => {
    if (Array.isArray(nodo)) {
      nodo.forEach(recorrer);
      return;
    }
    if (typeof nodo !== 'object' || nodo === null) return;
    const { type, value } = nodo as { type?: string; value?: unknown };
    if (type === 'ImportDeclaration') return;
    if ((type === 'Literal' || type === 'JSXText') && typeof value === 'string') frases.push(value);
    if (type === 'TemplateElement') frases.push((value as { cooked: string }).cooked);
    Object.values(nodo).forEach(recorrer);
  };
  recorrer(program.body);
  return frases.filter((frase) => /[a-záéíóúñ]\s+[a-záéíóúñ]/i.test(frase));
}

describe('textos para la persona que usa el panel', () => {
  it('reconoce lo que no debe verse', () => {
    for (const texto of [
      'Según CC-010',
      'Falta P-05',
      'Mira ADR-007',
      'Necesitas usuario.gestionar',
      'El campo local_id',
      'GET /v1/roles',
      'El servidor no responde',
      'Datos de ejemplo',
    ]) {
      expect(tieneTextoInterno(texto), texto).not.toBeNull();
    }
    expect(tieneTextoInterno('Todavía no hay ventas en este periodo')).toBeNull();
  });

  it('ninguna frase del panel suena a desarrollo', () => {
    const halladas = Object.entries(FUENTES).flatMap(([ruta, codigo]) =>
      frasesDe(ruta, codigo)
        .filter((frase) => tieneTextoInterno(frase) !== null)
        .map((frase) => `${ruta}: ${frase.trim()}`),
    );
    expect(Object.keys(FUENTES).length).toBeGreaterThan(50);
    expect(halladas).toEqual([]);
  });

  it('ninguna frase usa emojis', () => {
    const conEmoji = Object.entries(FUENTES).filter(([, codigo]) =>
      /\p{Extended_Pictographic}/u.test(codigo),
    );
    expect(conEmoji.map(([ruta]) => ruta)).toEqual([]);
  });
});
