import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';

const carpeta = (app: string) => fileURLToPath(new URL(`./apps/${app}/src`, import.meta.url));
const alias = { '@panel': carpeta('admin-web'), '@sitio': carpeta('sitio-web') };

export default defineConfig({
  test: {
    projects: [
      { test: { name: 'dominio', include: ['packages/*/tests/**/*.test.ts'] } },
      {
        test: {
          name: 'panel',
          include: ['apps/admin-web/tests/**/*.test.{ts,tsx}'],
          environment: 'jsdom',
          testTimeout: 20000,
          setupFiles: ['apps/admin-web/tests/preparar.ts'],
        },
      },
      {
        test: {
          name: 'pos',
          include: ['apps/pos-web/tests/**/*.test.{ts,tsx}'],
          environment: 'jsdom',
          testTimeout: 20000,
          setupFiles: ['apps/pos-web/tests/preparar.ts'],
        },
      },
      {
        resolve: { alias },
        test: {
          name: 'sitio',
          include: ['apps/sitio-web/tests/**/*.test.{ts,tsx}'],
          environment: 'jsdom',
          testTimeout: 20000,
          setupFiles: ['apps/admin-web/tests/preparar.ts'],
        },
      },
      {
        resolve: { alias },
        test: {
          name: 'interno',
          include: ['apps/backoffice/tests/**/*.test.{ts,tsx}'],
          environment: 'jsdom',
          testTimeout: 20000,
          setupFiles: ['apps/admin-web/tests/preparar.ts'],
        },
      },
    ],
  },
});
