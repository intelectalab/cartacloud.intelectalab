import { execFileSync } from 'node:child_process';
import { isDeepStrictEqual } from 'node:util';
import { resolver } from '../packages/dominio-ts/tests/adaptador-de-casos.ts';

const CANTIDAD = 5000;
const SEMILLA = 20261229;
const UN_INVALIDO_CADA = 10;
const FUERA_DE_RANGO = Number.MAX_SAFE_INTEGER + 1;

function crearAzar(semilla) {
  let estado = semilla;
  return () => {
    estado = (estado + 0x6d2b79f5) | 0;
    let mezcla = Math.imul(estado ^ (estado >>> 15), estado | 1);
    mezcla ^= mezcla + Math.imul(mezcla ^ (mezcla >>> 7), mezcla | 61);
    return ((mezcla ^ (mezcla >>> 14)) >>> 0) / 2 ** 32;
  };
}

const azar = crearAzar(SEMILLA);
const entero = (minimo, maximo) => minimo + Math.floor(azar() * (maximo - minimo + 1));
const elegir = (opciones) => opciones[entero(0, opciones.length - 1)];

function crearLinea() {
  const precio = elegir([entero(0, 20), entero(1, 5000), entero(1, 100000)]);
  const cantidad = elegir([entero(1, 20) * 1000, entero(1, 100) * 50, entero(1, 5000)]);
  const importe = Math.floor((precio * cantidad) / 1000);
  const afectacion = elegir(['10', '10', '20', '30']);
  return {
    precio_unit_cent: precio,
    cantidad_mil: cantidad,
    descuento_cent: elegir([0, 0, entero(0, importe), importe]),
    afectacion_igv: afectacion,
    tasa_bp: afectacion === '10' ? elegir([1050, 1500, 1800]) : 0,
  };
}

function crearEntrada() {
  return {
    lineas: Array.from({ length: entero(1, 12) }, crearLinea),
    bolsas: elegir([0, entero(1, 10)]),
    icbper_monto_cent: 50,
    recargo: elegir([
      null,
      { base: 'con_igv', bp: entero(0, 1300) },
      { base: 'sin_igv', bp: entero(0, 1300) },
    ]),
  };
}

const danos = [
  (entrada) => (entrada.lineas = []),
  (entrada) => (entrada.bolsas = elegir([-1, FUERA_DE_RANGO])),
  (entrada) => (entrada.icbper_monto_cent = -50),
  (entrada) => (entrada.recargo = { base: 'con_igv', bp: elegir([-1, Number.MAX_SAFE_INTEGER]) }),
  ...[
    { precio_unit_cent: -1 },
    { precio_unit_cent: FUERA_DE_RANGO },
    { precio_unit_cent: Number.MAX_SAFE_INTEGER, cantidad_mil: 2000 },
    { cantidad_mil: 0 },
    { cantidad_mil: -1000 },
    { descuento_cent: -1 },
    { descuento_cent: 1000000000 },
    { afectacion_igv: '40' },
    { afectacion_igv: '10', tasa_bp: 0 },
    { afectacion_igv: '20', tasa_bp: 1050 },
  ].map((cambio) => (entrada) => {
    if (entrada.lineas.length > 0) {
      Object.assign(elegir(entrada.lineas), cambio);
    }
  }),
];

const casos = Array.from({ length: CANTIDAD }, (_, indice) => {
  const entrada = crearEntrada();
  if (indice % UN_INVALIDO_CADA === 0) {
    Array.from({ length: entero(1, 2) }, () => elegir(danos)(entrada));
  }
  return { operacion: 'comprobante', entrada };
});

const php = JSON.parse(
  execFileSync('php', [`${import.meta.dirname}/../apps/api/tests/Calculo/resolver-casos.php`], {
    input: JSON.stringify(casos),
    env: { ...process.env, XDEBUG_MODE: 'off' },
    maxBuffer: 2 ** 28,
    encoding: 'utf8',
  }),
);
const typescript = casos.map(resolver);
const diferentes = casos.flatMap((_, indice) =>
  isDeepStrictEqual(php[indice], typescript[indice]) ? [] : [indice],
);
const rechazos = typescript.filter((resultado) => 'rechazo' in resultado).length;

console.log(`${php.length} comprobantes, ${diferentes.length} diferencias`);
console.log(`${rechazos} rechazos en la muestra`);

if (diferentes.length > 0) {
  const [indice] = diferentes;
  const primero = { caso: casos[indice], php: php[indice], typescript: typescript[indice] };
  console.error(JSON.stringify(primero, null, 2));
}
if (diferentes.length > 0 || php.length !== CANTIDAD) {
  process.exitCode = 1;
}
