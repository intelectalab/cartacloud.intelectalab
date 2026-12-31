import { readFileSync } from 'node:fs';
import { expect, it } from 'vitest';
import { ESCENAS, faltaConfirmar, ICONOS, SECCIONES, seccionNueva } from '../src/index.ts';
import type { Ajustes, Publicacion, TipoDeSeccion } from '../src/index.ts';

const archivo = new URL('../../../apps/api/database/sitio/contenido-inicial.json', import.meta.url);
const documentos = JSON.parse(readFileSync(archivo, 'utf8')) as (Publicacion & {
  tipo: 'ajustes' | 'pagina' | 'articulo';
})[];

function valoresDe(dato: unknown, clave: string): string[] {
  if (Array.isArray(dato)) return dato.flatMap((parte) => valoresDe(parte, clave));
  if (typeof dato !== 'object' || dato === null) return [];
  return Object.entries(dato).flatMap(([nombre, valor]) =>
    nombre === clave && typeof valor === 'string' ? [valor] : valoresDe(valor, clave),
  );
}

it('todo el contenido inicial se puede editar en el panel', () => {
  for (const { contenido } of documentos) {
    for (const { tipo, ...datos } of contenido.secciones ?? []) {
      const conocidos = SECCIONES[tipo].campos.map(({ clave }) => clave);
      expect(conocidos).toEqual(expect.arrayContaining(Object.keys(datos)));
    }
  }
});

it('usa solo íconos y demostraciones que existen', () => {
  const iconos = ICONOS.map(({ valor }) => valor);
  const escenas = ESCENAS.map(({ valor }) => valor);
  expect(valoresDe(documentos, 'icono').filter((icono) => !iconos.includes(icono))).toEqual([]);
  expect(valoresDe(documentos, 'escena').filter((escena) => !escenas.includes(escena))).toEqual([]);
});

it('ningún enlace interno lleva a una página que no existe', () => {
  const paginas = documentos.map(({ tipo, ruta }) => (tipo === 'articulo' ? `/blog${ruta}` : ruta));
  const rotos = valoresDe(documentos, 'destino').filter(
    (destino) => destino.startsWith('/') && !paginas.includes(destino.split(/[?#]/)[0] ?? ''),
  );
  expect(rotos).toEqual([]);
});

it('no se da por confirmado nada que el dueño no confirmó', () => {
  const ajustes = documentos.find(({ tipo }) => tipo === 'ajustes')?.contenido as Ajustes;
  expect(faltaConfirmar(ajustes)).toHaveLength(4);
  expect(
    faltaConfirmar({
      confirmado: { precios: true, promociones: true, contacto: true, legales: true },
    }),
  ).toEqual([]);
});

it.each(Object.keys(SECCIONES) as TipoDeSeccion[])(
  'una sección nueva de %s nace completa',
  (tipo) => {
    const { tipo: elegido, ...datos } = seccionNueva(tipo);
    expect(elegido).toBe(tipo);
    expect(Object.keys(datos)).toEqual(SECCIONES[tipo].campos.map(({ clave }) => clave));
  },
);
