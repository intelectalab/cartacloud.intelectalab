import { BookOpenText, ChefHat, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import { usePeticion } from '../api/contexto';
import { Boton } from '../componentes/Boton';
import { Cargando, ErrorDeCarga, Vacio } from '../componentes/Estados';
import { ListaDesplegable } from '../componentes/ListaDesplegable';
import { Tarjeta } from '../componentes/Tarjeta';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { deEntero, type DefinicionDeCampo } from '../formulario/campos';
import { listarTodo } from '../recursos/useTodo';
import { fechaCorta, porcentaje } from '../util/formato';
import { conUnidad, costoEnSoles, costoFino } from './cantidades';
import { FormularioConLineas } from './FormularioConLineas';
import { comoLinea, lineaVacia, type CampoDeLinea } from './lineas';
import type { RecetaAbierta, VersionDeReceta } from './tipos';

const LINEAS: readonly CampoDeLinea[] = [
  {
    clave: 'cantidad_neta_mil',
    etiqueta: () => 'Cantidad limpia',
    decimales: 3,
    maximo: 1000000000000,
    unidad: (insumo) => insumo?.unidad_consumo ?? '',
  },
  {
    clave: 'rendimiento_bp',
    etiqueta: () => 'Se aprovecha',
    decimales: 2,
    maximo: 10000,
    inicial: '100',
    unidad: () => '%',
  },
];
const PROCEDIMIENTO: DefinicionDeCampo = {
  clave: 'procedimiento',
  etiqueta: 'Cómo se prepara',
  tipo: 'parrafo',
  maximo: 5000,
};
const rinde = (unidad: string): DefinicionDeCampo => ({
  clave: 'rendimiento_mil',
  etiqueta: 'Cuánto sale de esta receta',
  tipo: 'decimal',
  decimales: 3,
  maximo: 2000000000,
  unidad,
  obligatorio: true,
});

export interface DuenoDeReceta {
  id: number | string;
  ruta: string;
  activo: boolean;
  preparacion?: { unidad: string };
}

function Ingredientes({ receta, dueno }: { receta: RecetaAbierta; dueno: DuenoDeReceta }) {
  const { version, costo, alergenos } = receta;
  if (version === null) return null;
  return (
    <>
      <ul className="renglones">
        {version.ingredientes.map((ingrediente) => (
          <li key={ingrediente.insumo_id}>
            <span>
              {ingrediente.nombre}
              {ingrediente.es_preparacion && <small>Preparación propia</small>}
              {ingrediente.rendimiento_bp < 10000 && (
                <small>
                  {`Se aprovecha ${porcentaje(ingrediente.rendimiento_bp)}: se usan ${conUnidad(ingrediente.cantidad_bruta_mil, ingrediente.unidad_consumo)}`}
                </small>
              )}
            </span>
            <span className="renglon-valor">
              {conUnidad(ingrediente.cantidad_neta_mil, ingrediente.unidad_consumo)}
              {ingrediente.costo_mc !== null && <small>{costoEnSoles(ingrediente.costo_mc)}</small>}
            </span>
          </li>
        ))}
      </ul>
      <dl className="datos">
        {dueno.preparacion && (
          <div>
            <dt>Sale de esta receta</dt>
            <dd>{conUnidad(version.rendimiento_mil, dueno.preparacion.unidad)}</dd>
          </div>
        )}
        {costo !== null && (
          <div>
            <dt>Costo</dt>
            <dd>
              {costo.sin_costo.length > 0
                ? `Falta el costo de ${costo.sin_costo.map(({ nombre }) => nombre).join(', ')}`
                : dueno.preparacion
                  ? `${costoEnSoles(costo.costo_mc)}, ${costoFino(costo.costo_unit_mc)} por ${dueno.preparacion.unidad}`
                  : costoEnSoles(costo.costo_mc)}
            </dd>
          </div>
        )}
        <div>
          <dt>Alérgenos</dt>
          <dd>{alergenos.length === 0 ? 'Ninguno marcado' : alergenos.join(', ')}</dd>
        </div>
        {version.procedimiento !== null && (
          <div>
            <dt>Cómo se prepara</dt>
            <dd className="procedimiento">{version.procedimiento}</dd>
          </div>
        )}
      </dl>
    </>
  );
}

function Versiones({
  dueno,
  actual,
  alElegir,
}: {
  dueno: DuenoDeReceta;
  actual: VersionDeReceta;
  alElegir: (numero: number) => void;
}) {
  const consulta = usePeticion(
    'productos',
    `${dueno.ruta}:${String(actual.id)}`,
    (cliente, senal) =>
      listarTodo<{ numero: number; vigente_desde: string; creado_por: string | null }>(
        cliente,
        `${dueno.ruta}/versiones`,
        {},
        senal,
      ),
  );
  if (consulta.tipo !== 'lista' || consulta.datos.length < 2) return null;
  return (
    <ListaDesplegable
      nombre="Versión"
      compacta
      valor={String(actual.numero)}
      opciones={consulta.datos.map(({ numero, vigente_desde, creado_por }) => ({
        valor: String(numero),
        nombre: `Versión ${String(numero)}`,
        detalle: [fechaCorta(vigente_desde), creado_por].filter(Boolean).join(', '),
      }))}
      alElegir={(numero) => {
        alElegir(Number(numero));
      }}
    />
  );
}

function Editor({
  dueno,
  version,
  alCerrar,
  alTerminar,
}: {
  dueno: DuenoDeReceta;
  version: VersionDeReceta | null;
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const { preparacion } = dueno;
  return (
    <FormularioConLineas
      titulo={version === null ? 'Nueva receta' : 'Cambiar la receta'}
      campos={() => (preparacion ? [rinde(preparacion.unidad)] : [])}
      inicial={{
        rendimiento_mil: version === null ? '' : deEntero(version.rendimiento_mil, 3),
        procedimiento: version?.procedimiento ?? '',
      }}
      camposDeLinea={() => LINEAS}
      lineasIniciales={
        version === null
          ? [lineaVacia(LINEAS)]
          : version.ingredientes.map((ingrediente) => comoLinea(LINEAS, { ...ingrediente }))
      }
      agregar="Agregar otro insumo"
      acepta={({ id }) => preparacion === undefined || String(id) !== String(dueno.id)}
      despues={[PROCEDIMIENTO]}
      ruta={dueno.ruta}
      cuerpoDe={(valores, ingredientes) => ({ ...valores, ingredientes })}
      aviso="La receta se guardó. Tus ventas pasadas no cambian."
      alCerrar={alCerrar}
      alTerminar={alTerminar}
    />
  );
}

function Abierta({ dueno }: { dueno: DuenoDeReceta }) {
  const { capacidades, capacidadesDeEmpresa } = useSesion();
  const { local } = useFiltros();
  const [numero, setNumero] = useState<number | null>(null);
  const [vuelta, setVuelta] = useState(0);
  const [editando, setEditando] = useState(false);
  const consulta = usePeticion(
    'productos',
    JSON.stringify([dueno.ruta, local, numero, vuelta]),
    (cliente, senal) => cliente.leer<RecetaAbierta>(dueno.ruta, { local_id: local, numero }, senal),
  );
  if (consulta.tipo === 'error') {
    return <ErrorDeCarga problema={consulta.problema} reintentar={consulta.reintentar} />;
  }
  if (consulta.tipo !== 'lista') return <Cargando />;
  const { version } = consulta.datos;
  const editar = capacidadesDeEmpresa.has('receta.editar') && (
    <Boton
      icono={version === null ? Plus : Pencil}
      motivo={dueno.activo ? null : 'Primero reactívalo'}
      onClick={() => {
        setEditando(true);
      }}
    >
      {version === null ? 'Escribir la receta' : 'Cambiar la receta'}
    </Boton>
  );
  return (
    <>
      {version === null ? (
        <Vacio icono={ChefHat} titulo="Todavía no tiene receta" accion={editar} />
      ) : (
        <>
          <div className="fila-de-botones">
            <Versiones dueno={dueno} actual={version} alElegir={setNumero} />
            {version.vigente && editar}
          </div>
          {!version.vigente && (
            <p className="nota">Estás viendo una versión anterior. Ya no se usa.</p>
          )}
          <Ingredientes receta={consulta.datos} dueno={dueno} />
          {local === null && capacidades.has('receta.ver_costo') && (
            <p className="nota">Elige un local en la barra de arriba para ver el costo.</p>
          )}
        </>
      )}
      {editando && (
        <Editor
          dueno={dueno}
          version={version}
          alCerrar={() => {
            setEditando(false);
          }}
          alTerminar={() => {
            setEditando(false);
            setNumero(null);
            setVuelta(vuelta + 1);
          }}
        />
      )}
    </>
  );
}

export function Receta({ dueno }: { dueno: DuenoDeReceta }) {
  const [abierta, setAbierta] = useState(false);
  return (
    <Tarjeta
      titulo="Receta"
      explica="Los insumos y las cantidades que lleva. Cada vez que alguien la abre queda en el historial."
    >
      {abierta ? (
        <Abierta dueno={dueno} />
      ) : (
        <Vacio
          icono={BookOpenText}
          accion={
            <Boton
              icono={BookOpenText}
              onClick={() => {
                setAbierta(true);
              }}
            >
              Ver la receta
            </Boton>
          }
        />
      )}
    </Tarjeta>
  );
}
