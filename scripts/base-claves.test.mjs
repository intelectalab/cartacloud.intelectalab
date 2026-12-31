import assert from 'node:assert/strict';
import { test } from 'node:test';
import { completarClaves } from './base-claves.mjs';

const CLAVES = ['DB_PASSWORD', 'DB_DUENO_PASSWORD', 'DB_ADMIN_PASSWORD', 'REDIS_PASSWORD'];

function valores(contenido) {
  return CLAVES.map((clave) => new RegExp(`^${clave}=(.*)$`, 'm').exec(contenido)?.[1]);
}

for (const [caso, contenido] of [
  ['vacías', 'DB_PASSWORD=\nDB_DUENO_PASSWORD=\nDB_ADMIN_PASSWORD=\nREDIS_PASSWORD=\n'],
  [
    'vacías con saltos de Windows',
    'DB_PASSWORD=\r\nDB_DUENO_PASSWORD=\r\nDB_ADMIN_PASSWORD=\r\nREDIS_PASSWORD=\r\n',
  ],
  ['ausentes', 'APP_NAME=CartaCloud\n'],
  ['ausentes y sin salto final', 'APP_NAME=CartaCloud'],
]) {
  test(`genera cuatro claves distintas cuando están ${caso}`, () => {
    const generadas = valores(completarClaves(contenido));
    for (const clave of generadas) {
      assert.match(clave, /^[0-9a-f]{32}\r?$/);
    }
    assert.equal(new Set(generadas).size, 4);
  });
}

test('conserva una clave ya escrita', () => {
  const [app, dueno] = valores(completarClaves('DB_PASSWORD=existente\nDB_DUENO_PASSWORD=\n'));
  assert.equal(app, 'existente');
  assert.match(dueno, /^[0-9a-f]{32}$/);
});

test('no cambia las demás líneas', () => {
  const ajenas = ['APP_NAME=CartaCloud', '', 'DB_USERNAME=cartacloud_app', 'OTRA_DB_PASSWORD='];
  const resultado = completarClaves([...ajenas, 'DB_PASSWORD=', ''].join('\n')).split('\n');
  assert.deepEqual(resultado.slice(0, ajenas.length), ajenas);
});
