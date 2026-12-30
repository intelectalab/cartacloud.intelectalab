import { existsSync } from 'node:fs';
import { connect } from 'node:net';

const ESPERA_MS = 2000;
const rutaEntorno = `${import.meta.dirname}/../apps/api/.env`;

if (existsSync(rutaEntorno)) {
  process.loadEnvFile(rutaEntorno);
}

const servidor = process.env.DB_HOST || '127.0.0.1';
const puerto = Number(process.env.DB_PORT || 5442);
const conexion = connect({ host: servidor, port: puerto, timeout: ESPERA_MS });

function avisar() {
  conexion.destroy();
  console.error(
    `PostgreSQL de CartaCloud no responde en ${servidor}:${puerto}. Enciende Docker Desktop y ejecuta: npm run base:iniciar`,
  );
  process.exitCode = 1;
}

conexion.on('connect', () => conexion.destroy());
conexion.on('timeout', avisar);
conexion.on('error', avisar);
