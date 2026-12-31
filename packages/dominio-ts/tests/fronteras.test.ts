import { fileURLToPath } from 'node:url';
import { ESLint } from 'eslint';
import { beforeAll, expect, it } from 'vitest';

const raiz = fileURLToPath(new URL('../../../', import.meta.url));
const eslint = new ESLint({ cwd: raiz });

async function reglasIncumplidas(codigo: string, archivo = 'index.ts'): Promise<string[]> {
  const resultados = await eslint.lintText(codigo, {
    filePath: `${raiz}packages/dominio-ts/src/${archivo}`,
  });
  return resultados.flatMap(({ messages }) =>
    messages.map(({ ruleId, message }) => ruleId ?? message),
  );
}

beforeAll(async () => {
  await reglasIncumplidas('export const a = 1;\n');
}, 60_000);

it.each(['react', 'react-dom', 'react-dom/client', 'vite', '../../../apps/pos-web/src/caja'])(
  'rechaza importar %s',
  async (modulo) => {
    expect(await reglasIncumplidas(`import '${modulo}';\n`)).toContain('no-restricted-imports');
  },
);

it('rechaza comentarios', async () => {
  expect(await reglasIncumplidas('// nota\nexport const a = 1;\n')).toContain(
    'local/sin-comentarios',
  );
});

it('acepta código puro', async () => {
  expect(await reglasIncumplidas('export const a = 1;\n')).toEqual([]);
});

const enFuncion = (expresion: string) =>
  `export const f = (a: number, b: number): unknown => [a, b, ${expresion}];\n`;

it.each([
  '18',
  '1050',
  '0.18',
  '1.18',
  '18n',
  'a / b',
  '(a /= b)',
  'a ** b',
  '(a **= b)',
  'Math.round(a)',
  'a.toFixed(2)',
  "parseFloat('1')",
  "Number.parseFloat('1')",
])('el cálculo rechaza %s', async (expresion) => {
  expect(await reglasIncumplidas(enFuncion(expresion), 'calculo/linea.ts')).toContain(
    'no-restricted-syntax',
  );
});

it.each(['10000', 'a % b', '-1', "'10'"])('el cálculo acepta %s', async (expresion) => {
  expect(await reglasIncumplidas(enFuncion(expresion), 'calculo/linea.ts')).toEqual([]);
});

it('solo redondeo.ts puede dividir', async () => {
  expect(await reglasIncumplidas(enFuncion('a / b'), 'calculo/redondeo.ts')).toEqual([]);
  expect(await reglasIncumplidas(enFuncion('18'), 'calculo/redondeo.ts')).toContain(
    'no-restricted-syntax',
  );
});
