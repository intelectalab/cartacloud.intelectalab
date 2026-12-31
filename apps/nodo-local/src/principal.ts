import { homedir } from 'node:os';
import { join } from 'node:path';
import { parseArgs } from 'node:util';
import { crearNodo } from './nodo.ts';

const PUERTO = 9180;
const NUBE = 'https://api.cartacloud.com';
const AYUDA = `Programa del local de CartaCloud

  registrar <código>   Activa este local con el código creado en el panel
  iniciar              Enciende el programa
  estado               Muestra si está encendido y conectado

  --datos <carpeta>    Dónde guarda su información
  --puerto <número>    Por defecto ${String(PUERTO)}
  --nube <dirección>   Por defecto ${NUBE}`;

const { values, positionals } = parseArgs({
  allowPositionals: true,
  options: {
    datos: { type: 'string' },
    puerto: { type: 'string' },
    nube: { type: 'string' },
    'con-servicio': { type: 'boolean' },
  },
});
const carpeta =
  values.datos ?? process.env['CARTACLOUD_NODO_DATOS'] ?? join(homedir(), '.cartacloud-nodo');
const puerto = Number(values.puerto ?? process.env['CARTACLOUD_NODO_PUERTO'] ?? PUERTO);
const [orden, codigo] = positionals;

async function registrar(): Promise<void> {
  if (codigo === undefined) throw new Error('Escribe el código que creaste en el panel.');
  const nodo = crearNodo({ carpeta });
  try {
    await nodo.nube.registrar(values.nube ?? NUBE, codigo);
    console.log('Listo. Este local quedó activado.');
  } finally {
    await nodo.detener();
  }
}

async function iniciar(): Promise<void> {
  const nodo = crearNodo({ carpeta });
  const usado = await nodo.escuchar(puerto, '0.0.0.0');
  nodo.acompanar();
  console.log(`Programa del local encendido en el puerto ${String(usado)}.`);
  const apagar = () => {
    void nodo.detener().then(() => process.exit(0));
  };
  process.once('SIGINT', apagar);
  process.once('SIGTERM', apagar);
  if (values['con-servicio'] === true) process.stdin.once('end', apagar).resume();
}

async function estado(): Promise<void> {
  const respuesta = await fetch(`http://127.0.0.1:${String(puerto)}/salud`).catch(() => null);
  if (respuesta === null) throw new Error('El programa del local está apagado.');
  console.log(JSON.stringify(await respuesta.json(), null, 2));
}

const ORDENES: Record<string, () => Promise<void>> = { registrar, iniciar, estado };
try {
  const accion = ORDENES[orden ?? ''];
  if (accion) await accion();
  else console.log(AYUDA);
} catch (motivo) {
  const mensaje = motivo instanceof Error ? motivo.message : String(motivo);
  console.error(
    mensaje.includes('database is locked')
      ? 'El programa del local ya está encendido. Detén el servicio y vuelve a intentarlo.'
      : mensaje,
  );
  process.exitCode = 1;
}
