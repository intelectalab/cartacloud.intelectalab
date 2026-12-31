import js from '@eslint/js';
import { defineConfig, globalIgnores } from 'eslint/config';
import reactHooks from 'eslint-plugin-react-hooks';
import tseslint from 'typescript-eslint';

const sinComentarios = {
  meta: { type: 'suggestion', messages: { comentario: 'El código no lleva comentarios.' } },
  create: ({ sourceCode, report }) => ({
    Program: () => {
      for (const { loc } of sourceCode.getAllComments()) {
        report({ loc, messageId: 'comentario' });
      }
    },
  }),
};

const sinNumerosAjenos = [
  {
    selector:
      ':matches(Literal[value=type(number)], Literal[bigint]):not([raw=/^(0|1|2|1000|10000)$/])',
    message: 'El cálculo solo usa los números de la fórmula. La tasa se recibe como dato.',
  },
  {
    selector: 'Identifier[name=/^(round|toFixed|parseFloat)$/]',
    message: 'El redondeo se hace solo con dividirRedondeando.',
  },
  {
    selector: ':matches(BinaryExpression[operator="**"], AssignmentExpression[operator="**="])',
    message: 'El cálculo no usa potencias.',
  },
];

const sinDivision = {
  selector: ':matches(BinaryExpression[operator="/"], AssignmentExpression[operator="/="])',
  message: 'La división solo se admite en redondeo.ts.',
};

export default defineConfig([
  globalIgnores([
    'apps/api/',
    'docs/',
    'Documentación/',
    'prototipos/',
    'plantillas/',
    '.claude/',
    '.agents/',
    '**/dist/',
  ]),
  js.configs.recommended,
  {
    linterOptions: { noInlineConfig: true },
    plugins: { local: { rules: { 'sin-comentarios': sinComentarios } } },
    rules: { 'local/sin-comentarios': 'error' },
  },
  {
    files: ['**/*.mjs'],
    languageOptions: { globals: { console: 'readonly', fetch: 'readonly', process: 'readonly' } },
  },
  {
    files: ['packages/*/src/**/*.ts'],
    extends: [tseslint.configs.strictTypeChecked],
    languageOptions: {
      parserOptions: { projectService: true, tsconfigRootDir: import.meta.dirname },
    },
  },
  {
    files: [
      'packages/*/tests/**/*.ts',
      '*.config.ts',
      'apps/{admin-web,pos-web,sitio-web,carta-web,backoffice}/*.config.ts',
    ],
    extends: [tseslint.configs.strict],
  },
  {
    files: ['apps/{admin-web,pos-web,sitio-web,carta-web,backoffice}/{src,tests}/**/*.{ts,tsx}'],
    extends: [tseslint.configs.strictTypeChecked, reactHooks.configs.flat['recommended-latest']],
    languageOptions: {
      parserOptions: { projectService: true, tsconfigRootDir: import.meta.dirname },
    },
    rules: {
      '@typescript-eslint/no-unused-vars': [
        'error',
        { varsIgnorePattern: '^_', argsIgnorePattern: '^_', ignoreRestSiblings: true },
      ],
    },
  },
  {
    files: ['apps/nodo-local/{src,tests}/**/*.ts'],
    extends: [tseslint.configs.strictTypeChecked],
    languageOptions: {
      globals: { process: 'readonly', console: 'readonly' },
      parserOptions: { projectService: true, tsconfigRootDir: import.meta.dirname },
    },
    rules: {
      'no-control-regex': 'off',
      '@typescript-eslint/no-unused-vars': ['error', { ignoreRestSiblings: true }],
    },
  },
  {
    files: ['packages/dominio-ts/src/**/*.ts'],
    rules: {
      'no-restricted-imports': [
        'error',
        {
          patterns: [
            {
              group: [
                'react',
                'react/*',
                'react-dom',
                'react-dom/*',
                'vite',
                'vite/*',
                '**/apps/**',
              ],
              message: 'El dominio no depende de la interfaz ni de las aplicaciones.',
            },
          ],
        },
      ],
    },
  },
  {
    files: ['packages/dominio-ts/src/calculo/**/*.ts'],
    rules: { 'no-restricted-syntax': ['error', ...sinNumerosAjenos, sinDivision] },
  },
  {
    files: ['packages/dominio-ts/src/calculo/redondeo.ts'],
    rules: { 'no-restricted-syntax': ['error', ...sinNumerosAjenos] },
  },
]);
