import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';

const raiz = `${import.meta.dirname}/..`;
const TABLAS_COMUNES = ['tasa_impuesto', 'capacidad', 'alergeno', 'feriado'];
const DUENO = 'cartacloud_dueno';
const ESQUEMA = 'apps/api/database/esquema';
const [rutaDocumentada = 'docs/schema.sql', ...rutasIndicadas] = process.argv.slice(2);
const rutasMigradas =
  rutasIndicadas.length > 0
    ? rutasIndicadas
    : [
        `${ESQUEMA}/inicial.sql`,
        `${ESQUEMA}/operacion_en_linea.sql`,
        `${ESQUEMA}/roles_y_permisos.sql`,
        `${ESQUEMA}/acceso.sql`,
        `${ESQUEMA}/caja_de_ambiente.sql`,
        `${ESQUEMA}/declaraciones_de_arqueo.sql`,
        `${ESQUEMA}/costos.sql`,
        `${ESQUEMA}/carta.sql`,
        `${ESQUEMA}/listas_de_precio.sql`,
        `${ESQUEMA}/pin_y_autorizacion_propia.sql`,
        `${ESQUEMA}/alerta_de_precio.sql`,
        `${ESQUEMA}/configuracion_y_personalizacion.sql`,
        `${ESQUEMA}/personal.sql`,
        `${ESQUEMA}/alergenos_y_compras.sql`,
        `${ESQUEMA}/dispositivos_y_sincronizacion.sql`,
        `${ESQUEMA}/clientes_y_eventos.sql`,
        `${ESQUEMA}/indices_de_reportes.sql`,
        `${ESQUEMA}/ia.sql`,
        `${ESQUEMA}/sitio_y_equipo_interno.sql`,
        `${ESQUEMA}/nodo_local.sql`,
        `${ESQUEMA}/puntos_de_atencion.sql`,
        `${ESQUEMA}/comprobantes_electronicos.sql`,
        `${ESQUEMA}/cadena.sql`,
        `${ESQUEMA}/canales.sql`,
        `${ESQUEMA}/gestion_diaria.sql`,
        `${ESQUEMA}/suscripciones_y_pronostico.sql`,
        `${ESQUEMA}/correo.sql`,
        `${ESQUEMA}/comercial.sql`,
        `${ESQUEMA}/cola_de_equipos.sql`,
      ];
const bases = {
  cartacloud_comparar_documentado: [rutaDocumentada],
  cartacloud_comparar_migrado: rutasMigradas,
};

function enContenedor(argumentos, entrada) {
  return execFileSync(
    'docker',
    ['compose', '--env-file', 'apps/api/.env', 'exec', '-T', 'postgres', ...argumentos],
    { cwd: raiz, input: entrada, encoding: 'utf8', maxBuffer: 2 ** 28 },
  );
}

function eliminar(base) {
  enContenedor(['dropdb', '-U', 'postgres', '--if-exists', base]);
}

function describir(base, rutas) {
  enContenedor(['createdb', '-U', 'postgres', '-O', DUENO, base]);
  for (const ruta of rutas) {
    enContenedor(
      ['psql', '-q', '-v', 'ON_ERROR_STOP=1', '-U', DUENO, '-d', base],
      readFileSync(`${raiz}/${ruta}`),
    );
  }
  const volcar = (...opciones) =>
    enContenedor(['pg_dump', '-U', 'postgres', '--no-owner', '--no-comments', ...opciones, base]);
  return [
    volcar('--schema-only'),
    volcar('--data-only', '--inserts', ...TABLAS_COMUNES.map((tabla) => `--table=${tabla}`)),
  ]
    .join('\n')
    .split('\n')
    .filter((linea) => !/^\\(un)?restrict /.test(linea));
}

function primeraDiferencia(documentado, migrado) {
  const indice = documentado.findIndex((linea, posicion) => linea !== migrado[posicion]);
  const posicion = indice === -1 ? documentado.length : indice;
  return posicion === documentado.length && migrado.length === posicion ? null : posicion;
}

try {
  Object.keys(bases).forEach(eliminar);
  const [documentado, migrado] = Object.entries(bases).map(([base, rutas]) =>
    describir(base, rutas),
  );
  const posicion = primeraDiferencia(documentado, migrado);
  if (posicion === null) {
    console.log('Los esquemas son iguales');
  } else {
    console.error(
      `Los esquemas son distintos.\n${rutaDocumentada}: ${documentado[posicion]}\n${rutasMigradas.join(' y ')}: ${migrado[posicion]}`,
    );
    process.exitCode = 1;
  }
} finally {
  Object.keys(bases).forEach(eliminar);
}
