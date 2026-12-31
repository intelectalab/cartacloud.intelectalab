import { fileURLToPath } from 'node:url';
import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite';

export default defineConfig({
  plugins: [react()],
  resolve: {
    alias: {
      '@panel': fileURLToPath(new URL('../admin-web/src', import.meta.url)),
      '@sitio': fileURLToPath(new URL('../sitio-web/src', import.meta.url)),
    },
  },
  server: {
    port: 5194,
    proxy: { '/v1': process.env['PANEL_API'] ?? 'http://127.0.0.1:8000' },
  },
});
