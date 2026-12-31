import { ArrowDownUp, Check, Pencil, Plus, Wheat } from 'lucide-react';
import { useState } from 'react';
import { useParams } from 'react-router';
import { useConsulta, useEnvio, usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { Detalle } from '../componentes/Detalle';
import { PanelLateral } from '../componentes/Dialogo';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { comoOpciones } from '../compras/tipos';
import { ElegirLocal } from '../personal/ElegirLocal';
import { AccionesDeRecurso } from '../recursos/AccionesDeRecurso';
import { RECURSOS, textoDe } from '../recursos/recursos';
import { listarTodo } from '../recursos/useTodo';
import { fechaCorta } from '../util/formato';
import { conSigno, conUnidad, costoFino } from './cantidades';
import { Receta } from './Receta';
import { MOVIMIENTOS, type Insumo, type Movimiento } from './tipos';

interface Alergeno {
  id: number;
  nombre: string;
}

function ElegirAlergenos({
  insumo,
  alergenos,
  alCerrar,
  alTerminar,
}: {
  insumo: Insumo;
  alergenos: readonly Alergeno[];
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const [elegidos, setElegidos] = useState<readonly number[]>(insumo.alergeno_ids ?? []);
  const guardar = async () => {
    const ruta = `${RUTAS.insumos.ruta}/${String(insumo.id)}`;
    if (!(await enviar('modificar', ruta, { alergeno_ids: elegidos }))) return;
    avisar('bien', 'Se guardaron los alérgenos.');
    alTerminar();
  };
  return (
    <PanelLateral
      titulo={`Alérgenos de ${insumo.nombre}`}
      alCerrar={alCerrar}
      pie={
        <>
          <Boton onClick={alCerrar}>Cancelar</Boton>
          <Boton
            variante="principal"
            motivo={enviando ? 'Guardando' : null}
            onClick={() => {
              void guardar();
            }}
          >
            Guardar
          </Boton>
        </>
      }
    >
      <AvisoDeProblema problema={problema} />
      <div className="fila-de-botones">
        {alergenos.map(({ id, nombre }) => {
          const puesto = elegidos.includes(id);
          return (
            <Boton
              key={id}
              icono={puesto ? Check : Plus}
              presionado={puesto}
              onClick={() => {
                setElegidos(puesto ? elegidos.filter((uno) => uno !== id) : [...elegidos, id]);
              }}
            >
              {nombre}
            </Boton>
          );
        })}
      </div>
    </PanelLateral>
  );
}

function Alergenos({ insumo, recargar }: { insumo: Insumo; recargar: () => void }) {
  const { capacidadesDeEmpresa } = useSesion();
  const [abierto, setAbierto] = useState(false);
  const consulta = usePeticion('alergenos', '', (cliente, senal) =>
    listarTodo<Alergeno>(cliente, RUTAS.alergenos.ruta, {}, senal),
  );
  const todos = consulta.tipo === 'lista' ? consulta.datos : [];
  const suyos = todos.filter(({ id }) => insumo.alergeno_ids?.includes(id));
  return (
    <Tarjeta
      titulo="Alérgenos"
      explica="Se suman a cada plato que lleva este insumo."
      accion={
        capacidadesDeEmpresa.has('receta.editar') && (
          <Boton
            icono={Pencil}
            motivo={
              !insumo.activo
                ? 'Primero reactiva el insumo'
                : consulta.tipo === 'lista'
                  ? null
                  : 'Cargando'
            }
            onClick={() => {
              setAbierto(true);
            }}
          >
            Elegir alérgenos
          </Boton>
        )
      }
    >
      <SegunConsulta consulta={consulta} espera="Los alérgenos aparecerán aquí">
        {() =>
          suyos.length === 0 ? (
            <Vacio icono={Wheat} titulo="No tiene alérgenos marcados" />
          ) : (
            <p>{suyos.map(({ nombre }) => nombre).join(', ')}</p>
          )
        }
      </SegunConsulta>
      {abierto && (
        <ElegirAlergenos
          insumo={insumo}
          alergenos={todos}
          alCerrar={() => {
            setAbierto(false);
          }}
          alTerminar={() => {
            setAbierto(false);
            recargar();
          }}
        />
      )}
    </Tarjeta>
  );
}

function Kardex({ insumo }: { insumo: Insumo }) {
  const { local } = useFiltros();
  const { capacidades } = useSesion();
  return (
    <Tarjeta titulo="Entradas y salidas" explica="Todo lo que movió su stock en este local.">
      {local === null ? (
        <ElegirLocal para="ver sus movimientos" />
      ) : (
        <TablaPorCursor<Movimiento>
          key={local}
          nombre="movimientos"
          ruta="insumos"
          subruta={`${String(insumo.id)}/kardex`}
          parametros={{ local_id: local }}
          sinBusqueda="Del más reciente al más antiguo"
          icono={ArrowDownUp}
          vacia="Todavía no se movió en este local"
          filtros={[{ id: 'tipo', nombre: 'Qué pasó', opciones: comoOpciones(MOVIMIENTOS) }]}
          claveDe={({ id }) => String(id)}
          columnas={[
            { id: 'fecha', titulo: 'Fecha', valor: ({ creado_en }) => fechaCorta(creado_en) },
            { id: 'tipo', titulo: 'Qué pasó', valor: ({ tipo }) => MOVIMIENTOS[tipo] ?? 'Otro' },
            {
              id: 'cantidad',
              titulo: 'Cantidad',
              numerica: true,
              valor: ({ cantidad_mil }) => conSigno(cantidad_mil, insumo.unidad_consumo),
            },
            {
              id: 'saldo',
              titulo: 'Quedó',
              numerica: true,
              valor: ({ saldo_mil }) => conUnidad(saldo_mil, insumo.unidad_consumo),
            },
            ...(capacidades.has('receta.ver_costo')
              ? [
                  {
                    id: 'costo',
                    titulo: 'Costo',
                    numerica: true,
                    valor: ({ costo_unit_mc }: Movimiento) =>
                      costo_unit_mc === null
                        ? null
                        : `${costoFino(costo_unit_mc)} por ${insumo.unidad_consumo}`,
                  },
                ]
              : []),
          ]}
        />
      )}
    </Tarjeta>
  );
}

export function DetalleDeInsumo() {
  const { id = '' } = useParams();
  const { capacidades } = useSesion();
  const consulta = useConsulta<Insumo>('insumos', {}, id);
  const recargar = () => {
    if (consulta.tipo === 'lista') consulta.recargar();
  };
  return (
    <SegunConsulta consulta={consulta} espera="Sus datos aparecerán aquí">
      {(insumo) => (
        <>
          <Detalle
            titulo={insumo.nombre}
            estado={insumo.activo ? undefined : 'archivado'}
            datos={[
              ...RECURSOS.insumos.columnas
                .filter(({ clave }) => clave !== 'nombre')
                .map((columna) => ({ nombre: columna.titulo, valor: textoDe(columna, insumo) })),
              {
                nombre: 'Equivale a',
                valor: `1 ${insumo.unidad_compra} trae ${String(insumo.factor_conversion)} ${insumo.unidad_consumo}`,
              },
              { nombre: 'Preparación propia', valor: insumo.es_preparacion ? 'Sí' : 'No' },
            ]}
            acciones={<AccionesDeRecurso recurso="insumos" fila={insumo} alCambiar={recargar} />}
          />
          <div className="bloques">
            {insumo.es_preparacion && capacidades.has('receta.ver') && (
              <Receta
                key={id}
                dueno={{
                  id: insumo.id,
                  ruta: `${RUTAS.insumos.ruta}/${String(insumo.id)}/receta`,
                  activo: insumo.activo,
                  preparacion: { unidad: insumo.unidad_consumo },
                }}
              />
            )}
            {(capacidades.has('receta.ver') || capacidades.has('receta.editar')) && (
              <Alergenos insumo={insumo} recargar={recargar} />
            )}
          </div>
          {capacidades.has('inventario.mover') && <Kardex insumo={insumo} />}
        </>
      )}
    </SegunConsulta>
  );
}
