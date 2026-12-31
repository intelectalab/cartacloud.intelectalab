import {
  Ban,
  Check,
  Circle,
  CircleCheck,
  CircleX,
  Image,
  PenLine,
  TriangleAlert,
  X,
} from 'lucide-react';
import { useState } from 'react';
import { useParams } from 'react-router';
import { useConsulta, useEnvio, usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { Detalle } from '../componentes/Detalle';
import { Confirmacion } from '../componentes/Dialogo';
import { SegunConsulta } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { useSesion } from '../estructura/sesion';
import { fechaCorta, porcentaje } from '../util/formato';
import { Incidencias, ReportarIncidencia } from './Incidencias';
import { ResponderPunto } from './ResponderPunto';
import { ESTADOS_DE_LISTA, MOMENTOS, type ListaCompleta, type PuntoRespondido } from './tipos';

function Foto({ lista, punto }: { lista: string; punto: number }) {
  const ruta = `${RUTAS.listasLlenadas.ruta}/${lista}/fotos/${String(punto)}`;
  const consulta = usePeticion('listasLlenadas', ruta, (cliente, senal) =>
    cliente.leer<{ foto: string }>(ruta, {}, senal),
  );
  return (
    <SegunConsulta consulta={consulta} espera="La foto aparecerá aquí">
      {({ foto }) => <img className="foto-guardada" src={foto} alt="Foto del punto" />}
    </SegunConsulta>
  );
}

function PuntoDeLista({
  lista,
  punto,
  puede,
  enviando,
  alResponder,
  alAbrir,
  alReportar,
}: {
  lista: ListaCompleta;
  punto: PuntoRespondido;
  puede: boolean;
  enviando: boolean;
  alResponder: (punto: PuntoRespondido) => void;
  alAbrir: (punto: PuntoRespondido, cumple: boolean) => void;
  alReportar: (punto: PuntoRespondido) => void;
}) {
  const [conFoto, setConFoto] = useState(false);
  const { respuesta } = punto;
  const Icono = respuesta === null ? Circle : respuesta.cumple ? CircleCheck : CircleX;
  const estado = respuesta === null ? 'Sin responder' : respuesta.cumple ? 'Cumple' : 'No cumple';
  const tono = respuesta === null ? '' : respuesta.cumple ? 'punto-bien' : 'punto-mal';
  return (
    <li className={tono}>
      <Icono size={20} aria-hidden />
      <div className="punto-texto">
        <strong>{punto.texto}</strong>
        <p>
          {[
            estado,
            punto.obligatorio ? 'Obligatorio' : 'Opcional',
            ...(punto.exige_foto ? ['Con foto'] : []),
            ...(respuesta?.respondio ? [respuesta.respondio] : []),
          ].join(' · ')}
        </p>
        {respuesta?.comentario && <p>{respuesta.comentario}</p>}
        {conFoto && <Foto lista={lista.id} punto={punto.id} />}
      </div>
      <div className="punto-acciones">
        {respuesta?.con_foto && (
          <Boton
            icono={Image}
            variante="tenue"
            abierto={conFoto}
            nombre={`${conFoto ? 'Ocultar' : 'Ver'} la foto de ${punto.texto}`}
            onClick={() => {
              setConFoto(!conFoto);
            }}
          />
        )}
        {puede && (
          <>
            <Boton
              icono={TriangleAlert}
              variante="tenue"
              nombre={`Reportar una incidencia sobre ${punto.texto}`}
              onClick={() => {
                alReportar(punto);
              }}
            />
            <Boton
              icono={Check}
              nombre={`Cumple: ${punto.texto}`}
              presionado={respuesta?.cumple === true}
              motivo={enviando ? 'Guardando' : null}
              onClick={() => {
                if (punto.exige_foto && respuesta?.con_foto !== true) alAbrir(punto, true);
                else alResponder(punto);
              }}
            />
            <Boton
              icono={X}
              nombre={`No cumple: ${punto.texto}`}
              presionado={respuesta?.cumple === false}
              onClick={() => {
                alAbrir(punto, false);
              }}
            />
          </>
        )}
      </div>
    </li>
  );
}

type Abierto =
  | { tipo: 'firmar' | 'anular' }
  | { tipo: 'responder'; punto: PuntoRespondido; cumple: boolean }
  | { tipo: 'reportar'; punto: PuntoRespondido };

function Ficha({ lista, recargar }: { lista: ListaCompleta; recargar: () => void }) {
  const { capacidades } = useSesion();
  const avisar = useAvisar();
  const { enviar, enviando, problema } = useEnvio();
  const [abierto, setAbierto] = useState<Abierto | null>(null);
  const [reportes, setReportes] = useState(0);
  const ruta = `${RUTAS.listasLlenadas.ruta}/${lista.id}`;
  const puede =
    lista.estado === 'en_curso' &&
    capacidades.has(lista.momento === 'auditoria' ? 'configuracion.editar' : 'turno.cerrar');
  const cerrar = () => {
    setAbierto(null);
  };
  const terminar = () => {
    cerrar();
    recargar();
  };
  const cumplir = async ({ id }: PuntoRespondido) => {
    if (await enviar('crear', `${ruta}/respuestas`, { item_id: id, cumple: true })) recargar();
  };
  const firmar = async () => {
    cerrar();
    if ((await enviar('crear', `${ruta}/firma`, undefined)) === null) return;
    avisar('bien', 'La lista quedó firmada.');
    recargar();
  };
  const faltan = lista.faltan.length;
  return (
    <>
      <Detalle
        titulo={lista.lista}
        estado={ESTADOS_DE_LISTA[lista.estado]}
        datos={[
          { nombre: 'Local', valor: lista.local },
          { nombre: 'Tipo', valor: MOMENTOS[lista.momento] },
          {
            nombre: 'Empezó',
            valor: `${lista.empezo ?? 'Sin dato'}, ${fechaCorta(lista.iniciado_en)}`,
          },
          ...(lista.firmado_en === null
            ? []
            : [
                {
                  nombre: 'Firmó',
                  valor: `${lista.firmo ?? 'Sin dato'}, ${fechaCorta(lista.firmado_en)}`,
                },
              ]),
          ...(lista.puntaje_bp === null
            ? []
            : [{ nombre: 'Puntaje', valor: porcentaje(lista.puntaje_bp) }]),
          ...(lista.anulada_motivo === null
            ? []
            : [{ nombre: 'Por qué se anuló', valor: lista.anulada_motivo }]),
        ]}
        acciones={
          puede && (
            <>
              <Boton
                icono={Ban}
                onClick={() => {
                  setAbierto({ tipo: 'anular' });
                }}
              >
                Anular
              </Boton>
              <Boton
                icono={PenLine}
                variante="principal"
                motivo={
                  enviando
                    ? 'Guardando'
                    : faltan === 0
                      ? null
                      : faltan === 1
                        ? 'Falta 1 punto obligatorio'
                        : `Faltan ${String(faltan)} puntos obligatorios`
                }
                onClick={() => {
                  setAbierto({ tipo: 'firmar' });
                }}
              >
                Firmar
              </Boton>
            </>
          )
        }
      />
      <Tarjeta titulo="Puntos">
        <AvisoDeProblema problema={problema} />
        <ul className="puntos-de-lista">
          {lista.items.map((punto) => (
            <PuntoDeLista
              key={punto.id}
              lista={lista}
              punto={punto}
              puede={puede}
              enviando={enviando}
              alResponder={(uno) => {
                void cumplir(uno);
              }}
              alAbrir={(uno, cumple) => {
                setAbierto({ tipo: 'responder', punto: uno, cumple });
              }}
              alReportar={(uno) => {
                setAbierto({ tipo: 'reportar', punto: uno });
              }}
            />
          ))}
        </ul>
      </Tarjeta>
      <Tarjeta titulo="Incidencias">
        <Incidencias key={reportes} ejecucion={lista.id} />
      </Tarjeta>
      {abierto?.tipo === 'responder' && (
        <ResponderPunto
          punto={abierto.punto}
          cumple={abierto.cumple}
          ruta={`${ruta}/respuestas`}
          alCerrar={cerrar}
          alTerminar={terminar}
        />
      )}
      {abierto?.tipo === 'reportar' && (
        <ReportarIncidencia
          local={lista.local_id}
          origen={{ ejecucion_id: lista.id, item_id: abierto.punto.id }}
          punto={abierto.punto.texto}
          alCerrar={cerrar}
          alTerminar={() => {
            cerrar();
            setReportes(reportes + 1);
          }}
        />
      )}
      {abierto?.tipo === 'firmar' && (
        <Confirmacion
          titulo="Firmar la lista"
          aceptar="Firmar"
          alCancelar={cerrar}
          alAceptar={() => {
            void firmar();
          }}
        >
          <p>Queda con tu nombre y la hora. Después no se puede cambiar.</p>
        </Confirmacion>
      )}
      {abierto?.tipo === 'anular' && (
        <ConfirmarConMotivo
          titulo="Anular la lista"
          aceptar="Anular"
          ruta={`${ruta}/anulacion`}
          alCerrar={cerrar}
          alTerminar={() => {
            avisar('bien', 'La lista quedó anulada.');
            terminar();
          }}
        >
          Se conserva lo respondido, pero ya no se podrá firmar.
        </ConfirmarConMotivo>
      )}
    </>
  );
}

export function DetalleDeListaLlenada() {
  const { id = '' } = useParams();
  const consulta = useConsulta<ListaCompleta>('listasLlenadas', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="La lista aparecerá aquí">
      {(lista) => (
        <Ficha
          lista={lista}
          recargar={() => {
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </SegunConsulta>
  );
}
