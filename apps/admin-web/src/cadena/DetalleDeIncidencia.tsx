import { CircleCheck, Play } from 'lucide-react';
import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { useConsulta, useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta } from '../componentes/Estados';
import { useConFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { fechaCorta } from '../util/formato';
import { ESTADOS_DE_INCIDENCIA, type Incidencia } from './tipos';

function Ficha({ incidencia, recargar }: { incidencia: Incidencia; recargar: () => void }) {
  const { capacidades } = useSesion();
  const conFiltros = useConFiltros();
  const avisar = useAvisar();
  const { enviar, enviando, problema } = useEnvio();
  const [resolviendo, setResolviendo] = useState(false);
  const ruta = `${RUTAS.incidencias.ruta}/${String(incidencia.id)}`;
  const atender = async () => {
    if ((await enviar('crear', `${ruta}/atencion`, undefined)) === null) return;
    avisar('bien', 'Quedó en curso, a tu nombre.');
    recargar();
  };
  return (
    <>
      <Detalle
        titulo="Incidencia"
        estado={ESTADOS_DE_INCIDENCIA[incidencia.estado]}
        datos={[
          { nombre: 'Qué pasó', valor: incidencia.descripcion },
          ...(incidencia.punto === null ? [] : [{ nombre: 'Punto', valor: incidencia.punto }]),
          { nombre: 'Local', valor: incidencia.local },
          { nombre: 'Fecha', valor: fechaCorta(incidencia.creado_en) },
          { nombre: 'Reportó', valor: incidencia.reporto ?? 'Sin dato' },
          ...(incidencia.ejecucion_id === null
            ? []
            : [
                {
                  nombre: 'Lista',
                  valor: (
                    <Link to={conFiltros(`/personal/listas/${incidencia.ejecucion_id}`)}>
                      Ver la lista
                    </Link>
                  ),
                },
              ]),
          ...(incidencia.atendio === null
            ? []
            : [{ nombre: 'La atiende', valor: incidencia.atendio }]),
          ...(incidencia.solucion === null
            ? []
            : [{ nombre: 'Qué se hizo', valor: incidencia.solucion }]),
          ...(incidencia.resuelta_en === null
            ? []
            : [{ nombre: 'Se resolvió', valor: fechaCorta(incidencia.resuelta_en) }]),
        ]}
        acciones={
          incidencia.estado !== 'resuelta' &&
          capacidades.has('reporte.operativo') && (
            <>
              {incidencia.estado === 'abierta' && (
                <Boton
                  icono={Play}
                  motivo={enviando ? 'Guardando' : null}
                  onClick={() => {
                    void atender();
                  }}
                >
                  Atender
                </Boton>
              )}
              <Boton
                icono={CircleCheck}
                variante="principal"
                onClick={() => {
                  setResolviendo(true);
                }}
              >
                Resolver
              </Boton>
            </>
          )
        }
      >
        <AvisoDeProblema problema={problema} />
      </Detalle>
      {resolviendo && (
        <FormularioCorto
          titulo="Resolver la incidencia"
          ruta={`${ruta}/solucion`}
          hecho="La incidencia quedó resuelta."
          campos={[
            {
              clave: 'solucion',
              etiqueta: 'Qué se hizo',
              tipo: 'parrafo',
              maximo: 500,
              obligatorio: true,
            },
          ]}
          alCerrar={() => {
            setResolviendo(false);
          }}
          alTerminar={() => {
            setResolviendo(false);
            recargar();
          }}
        />
      )}
    </>
  );
}

export function DetalleDeIncidencia() {
  const { id = '' } = useParams();
  const consulta = useConsulta<Incidencia>('incidencias', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="La incidencia aparecerá aquí">
      {(incidencia) => (
        <Ficha
          incidencia={incidencia}
          recargar={() => {
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </SegunConsulta>
  );
}
