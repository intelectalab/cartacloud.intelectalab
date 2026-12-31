import { randomBytes } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { parseEnv } from 'node:util';

const CLAVES = ['DB_PASSWORD', 'DB_DUENO_PASSWORD', 'DB_ADMIN_PASSWORD', 'REDIS_PASSWORD'];

export function completarClaves(contenido) {
  return CLAVES.reduce((texto, clave) => {
    const linea = `${clave}=${randomBytes(16).toString('hex')}`;
    const vacia = new RegExp(`^${clave}=[ \\t]*(?=\\r?$)`, 'm');
    if (vacia.test(texto)) {
      return texto.replace(vacia, linea);
    }
    if (new RegExp(`^${clave}=`, 'm').test(texto)) {
      return texto;
    }
    const separador = texto === '' || texto.endsWith('\n') ? '' : '\n';
    return `${texto}${separador}${linea}\n`;
  }, contenido);
}

function textoDeCredenciales(entorno) {
  const base = `${entorno.DB_HOST}:${entorno.DB_PORT}`;
  return [
    'PostgreSQL y Redis de CartaCloud en esta PC',
    '',
    `Servidor: ${base}`,
    'Bases: cartacloud y cartacloud_pruebas',
    '',
    `Aplicación: ${entorno.DB_USERNAME} / ${entorno.DB_PASSWORD}`,
    `Dueño de las tablas: ${entorno.DB_DUENO_USERNAME} / ${entorno.DB_DUENO_PASSWORD}`,
    `Administrador: postgres / ${entorno.DB_ADMIN_PASSWORD}`,
    '',
    `Redis: ${entorno.REDIS_HOST ?? '127.0.0.1'}:${entorno.REDIS_PORT ?? '6381'} / ${entorno.REDIS_PASSWORD}`,
    '',
  ].join('\n');
}

if (import.meta.main) {
  const raiz = `${import.meta.dirname}/..`;
  const rutaEntorno = `${raiz}/apps/api/.env`;
  const contenido = completarClaves(readFileSync(rutaEntorno, 'utf8'));
  writeFileSync(rutaEntorno, contenido);
  console.log('apps/api/.env');

  if (existsSync(`${raiz}/Documentación`)) {
    mkdirSync(`${raiz}/Documentación/Credenciales`, { recursive: true });
    writeFileSync(
      `${raiz}/Documentación/Credenciales/desarrollo.txt`,
      textoDeCredenciales(parseEnv(contenido)),
    );
    console.log('Documentación/Credenciales/desarrollo.txt');
  }
}
