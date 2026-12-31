import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite';

export default defineConfig({
  plugins: [react()],
  server: {
    port: 5190,
    proxy: { '/v1': process.env['PANEL_API'] ?? 'http://127.0.0.1:8000' },
  },
});
