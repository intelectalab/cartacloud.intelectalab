import { ListChecks, Plus } from 'lucide-react';
import { useState } from 'react';
import { useNavigate } from 'react-router';
import { usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { useConFiltros, useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { listarTodo } from '../recursos/useTodo';
import { fechaCorta, porcentaje } from '../util/formato';
import { Cumplimiento } from './Cumplimiento';
import { Incidencias } from './Incidencias';
import { Segmentos } from './Segmentos';
import {
  comoOpciones,
  ESTADOS_DE_LISTA,
  MOMENTOS,
  OPCIONES_DE_MOMENTO,
  type ListaLlenada,
  type Plantilla,
} from './tipos';

function EmpezarLista({
  local,
  alCerrar,
  alEmpezar,
}: {
  local: string;
  alCerrar: () => void;
  alEmpezar: (id: string) => void;
}) {
  const { capacidades } = useSesion();
  const consulta = usePeticion('listasDeControl', 'activas', (cliente, senal) =>
    listarTodo<Plantilla>(cliente, RUTAS.listasDeControl.ruta, { activas: 'true' }, senal),
  );
  const listas = (consulta.tipo === 'lista' ? consulta.datos : []).filter(
    ({ momento }) => momento !== 'auditoria' || capacidades.has('configuracion.editar'),
  );
  return (
    <FormularioCorto
      titulo="Empezar una lista"
      guardar="Empezar"
      ruta={RUTAS.listasLlenadas.ruta}
      hecho="La lista está lista para llenar."
      campos={[
        {
          clave: 'plantilla_id',
          etiqueta: 'Lista',
          tipo: 'lista',
          numerica: true,
          obligatorio: true,
          opciones: listas.map(({ id, nombre, momento }) => ({
            valor: String(id),
            nombre,
            detalle: MOMENTOS[momento],
          })),
        },
      ]}
      cuerpoDe={(valores) => ({ ...valores, local_id: Number(local) })}
      alCerrar={alCerrar}
      alTerminar={(respuesta) => {
        alEmpezar((respuesta as { id: string }).id);
      }}
    >
      {consulta.tipo === 'lista' && listas.length === 0 && (
        <p>Todavía no hay listas para llenar. Se crean en Configuración, Listas de control.</p>
      )}
    </FormularioCorto>
  );
}

function Llenadas() {
  const { capacidades } = useSesion();
  const { local } = useFiltros();
  const navegar = useNavigate();
  const conFiltros = useConFiltros();
  const [abierto, setAbierto] = useState(false);
  const plantillas = usePeticion('listasDeControl', 'todas', (cliente, senal) =>
    listarTodo<Plantilla>(cliente, RUTAS.listasDeControl.ruta, {}, senal),
  );
  return (
    <>
      <TablaPorCursor<ListaLlenada>
        nombre="listas llenadas"
        ruta="listasLlenadas"
        parametros={{ local_id: local }}
        icono={ListChecks}
        vacia="Tus listas de control aparecerán aquí"
        filtros={[
          { id: 'estado', nombre: 'Estado', opciones: comoOpciones(ESTADOS_DE_LISTA) },
          { id: 'momento', nombre: 'Tipo', opciones: OPCIONES_DE_MOMENTO },
          {
            id: 'plantilla_id',
            nombre: 'Lista',
            opciones: (plantillas.tipo === 'lista' ? plantillas.datos : []).map(
              ({ id, nombre }) => ({ valor: String(id), nombre }),
            ),
          },
        ]}
        claveDe={({ id }) => id}
        destinoDe={({ id }) => `/personal/listas/${id}`}
        columnas={[
          { id: 'lista', titulo: 'Lista', valor: ({ lista }) => lista },
          { id: 'momento', titulo: 'Tipo', valor: ({ momento }) => MOMENTOS[momento] },
          { id: 'local', titulo: 'Local', valor: (una) => una.local },
          { id: 'inicio', titulo: 'Empezó', valor: ({ iniciado_en }) => fechaCorta(iniciado_en) },
          { id: 'estado', titulo: 'Estado', valor: ({ estado }) => ESTADOS_DE_LISTA[estado] },
          {
            id: 'puntaje',
            titulo: 'Puntaje',
            numerica: true,
            valor: ({ puntaje_bp }) => (puntaje_bp === null ? null : porcentaje(puntaje_bp)),
          },
        ]}
        accionPrincipal={
          capacidades.has('turno.cerrar') && (
            <Boton
              icono={Plus}
              variante="principal"
              motivo={local === null ? 'Elige un local arriba' : null}
              onClick={() => {
                setAbierto(true);
              }}
            >
              Empezar lista
            </Boton>
          )
        }
      />
      {abierto && local !== null && (
        <EmpezarLista
          local={local}
          alCerrar={() => {
            setAbierto(false);
          }}
          alEmpezar={(id) => {
            void navegar(conFiltros(`/personal/listas/${id}`));
          }}
        />
      )}
    </>
  );
}

export const ListasDeControl = () => (
  <Segmentos
    nombre="Listas de control"
    parametro="de"
    segmentos={[
      { id: 'cumplimiento', nombre: 'Cumplimiento', contenido: <Cumplimiento /> },
      { id: 'listas', nombre: 'Listas', contenido: <Llenadas /> },
      { id: 'incidencias', nombre: 'Incidencias', contenido: <Incidencias /> },
    ]}
  />
);
