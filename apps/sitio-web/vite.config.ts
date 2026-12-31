import { fileURLToPath } from 'node:url';
import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite';

export default defineConfig(({ isSsrBuild }) => ({
  plugins: [react()],
  resolve: { alias: { '@panel': fileURLToPath(new URL('../admin-web/src', import.meta.url)) } },
  build: { outDir: 'dist/publico', emptyOutDir: true, copyPublicDir: isSsrBuild !== true },
  ssr: { noExternal: ['lucide-react'] },
  server: {
    port: 5193,
    proxy: { '/v1': process.env['PANEL_API'] ?? 'http://127.0.0.1:8000' },
  },
}));
