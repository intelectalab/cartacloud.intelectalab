import { createHash } from 'node:crypto';
import { readdirSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import react from '@vitejs/plugin-react';
import { defineConfig, type Plugin } from 'vite';

const servidor = {
  port: 5191,
  strictPort: true,
  proxy: { '/v1': process.env['POS_API'] ?? 'http://127.0.0.1:8000' },
};

const paraGuardar = (archivo: string): boolean =>
  !archivo.endsWith('.woff') && !/(cyrillic|greek|vietnamese|devanagari)/.test(archivo);

const guardarSinRed = (): Plugin => ({
  name: 'guardar-sin-red',
  apply: 'build',
  generateBundle(_opciones, paquete) {
    const trabajador = paquete['trabajador.js'];
    if (trabajador?.type !== 'chunk') throw new Error('Falta el trabajador sin red');
    const carpeta = new URL('./public/', import.meta.url);
    const publicos = readdirSync(carpeta);
    const archivos = [...Object.keys(paquete), ...publicos]
      .filter((archivo) => archivo !== 'trabajador.js' && archivo !== 'index.html')
      .filter(paraGuardar)
      .map((archivo) => `/${archivo}`);
    const resumen = createHash('sha256').update(archivos.join());
    for (const publico of publicos) resumen.update(readFileSync(new URL(publico, carpeta)));
    const huella = resumen.digest('hex').slice(0, 12);
    trabajador.code = trabajador.code
      .replaceAll('__VERSION__', huella)
      .replaceAll('__ARCHIVOS__', ['/', ...archivos].join('|'));
  },
});

export default defineConfig({
  plugins: [react(), guardarSinRed()],
  resolve: { alias: { '@panel': fileURLToPath(new URL('../admin-web/src', import.meta.url)) } },
  server: servidor,
  preview: servidor,
  build: {
    rollupOptions: {
      input: { principal: 'index.html', trabajador: 'src/trabajador.ts' },
      output: {
        entryFileNames: ({ name }) =>
          name === 'trabajador' ? 'trabajador.js' : 'assets/[name]-[hash].js',
      },
    },
  },
});
