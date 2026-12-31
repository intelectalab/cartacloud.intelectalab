import { readFileSync } from 'node:fs';
import { expect, it } from 'vitest';
import { elegirPrecio } from '../src/index.ts';

interface Caso {
  descripcion: string;
  local_id: number;
  canal: string;
  precios: {
    lista_precio_id: number;
    local_id: number | null;
    canal: string | null;
    precio_cent: number;
  }[];
  lista_elegida: number | null;
}

const ruta = new URL('../../casos-calculo/eleccion-de-precio.json', import.meta.url);
const { casos } = JSON.parse(readFileSync(ruta, 'utf8')) as { casos: Caso[] };

it.each(casos)('$descripcion', ({ local_id, canal, precios, lista_elegida }) => {
  const vigentes = precios.map((precio) => ({
    listaId: precio.lista_precio_id,
    localId: precio.local_id,
    canal: precio.canal,
    precioCent: precio.precio_cent,
  }));
  expect(elegirPrecio(local_id, canal, vigentes)?.listaId ?? null).toBe(lista_elegida);
});
