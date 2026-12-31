import { Plus, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { fechaCorta } from '../util/formato';
import { comoOpciones, ESTADOS_DE_INCIDENCIA, type Incidencia } from './tipos';

export function ReportarIncidencia({
  local,
  origen,
  punto,
  alCerrar,
  alTerminar,
}: {
  local: number;
  origen?: { ejecucion_id: string; item_id?: number };
  punto?: string | undefined;
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  return (
    <FormularioCorto
      titulo="Reportar una incidencia"
      guardar="Reportar"
      ruta={RUTAS.incidencias.ruta}
      hecho="La incidencia se reportó. El gerente la verá en sus avisos."
      campos={[
        {
          clave: 'descripcion',
          etiqueta: 'Qué pasó',
          tipo: 'parrafo',
          maximo: 500,
          obligatorio: true,
        },
      ]}
      cuerpoDe={(valores) => ({ ...valores, ...origen, local_id: local })}
      alCerrar={alCerrar}
      alTerminar={alTerminar}
    >
      {punto !== undefined && <p>{`Sobre: ${punto}`}</p>}
    </FormularioCorto>
  );
}

export function Incidencias({ ejecucion }: { ejecucion?: string }) {
  const { capacidades } = useSesion();
  const { local } = useFiltros();
  const [abierto, setAbierto] = useState(false);
  const [version, setVersion] = useState(0);
  return (
    <>
      <TablaPorCursor<Incidencia>
        nombre="incidencias"
        ruta="incidencias"
        parametros={ejecucion === undefined ? { local_id: local } : { ejecucion_id: ejecucion }}
        version={version}
        icono={TriangleAlert}
        vacia={ejecucion === undefined ? 'No hay incidencias' : 'Esta lista no tiene incidencias'}
        filtros={
          ejecucion === undefined
            ? [{ id: 'estado', nombre: 'Estado', opciones: comoOpciones(ESTADOS_DE_INCIDENCIA) }]
            : []
        }
        claveDe={({ id }) => String(id)}
        destinoDe={({ id }) => `/personal/incidencias/${String(id)}`}
        columnas={[
          { id: 'descripcion', titulo: 'Qué pasó', valor: ({ descripcion }) => descripcion },
          { id: 'local', titulo: 'Local', valor: (una) => una.local },
          { id: 'fecha', titulo: 'Fecha', valor: ({ creado_en }) => fechaCorta(creado_en) },
          { id: 'reporto', titulo: 'Reportó', valor: ({ reporto }) => reporto },
          { id: 'estado', titulo: 'Estado', valor: ({ estado }) => ESTADOS_DE_INCIDENCIA[estado] },
        ]}
        accionPrincipal={
          ejecucion === undefined &&
          capacidades.has('turno.cerrar') && (
            <Boton
              icono={Plus}
              variante="principal"
              motivo={local === null ? 'Elige un local arriba' : null}
              onClick={() => {
                setAbierto(true);
              }}
            >
              Reportar incidencia
            </Boton>
          )
        }
      />
      {abierto && local !== null && (
        <ReportarIncidencia
          local={Number(local)}
          alCerrar={() => {
            setAbierto(false);
          }}
          alTerminar={() => {
            setAbierto(false);
            setVersion(version + 1);
          }}
        />
      )}
    </>
  );
}
