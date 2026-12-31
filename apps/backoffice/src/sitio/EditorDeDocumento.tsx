import {
  CAMPOS_DE_AJUSTES,
  CAMPOS_DE_ARTICULO,
  SECCIONES,
  seccionNueva,
  type CampoDelSitio,
  type TipoDeSeccion,
} from '@cartacloud/contenido-sitio';
import { useConsulta, useEnvio } from '@panel/api/contexto';
import { AvisoDeProblema } from '@panel/componentes/AvisoDeProblema';
import { useAvisar } from '@panel/componentes/Avisos';
import { Boton } from '@panel/componentes/Boton';
import { ConfirmarConMotivo } from '@panel/componentes/ConfirmarConMotivo';
import { PanelLateral } from '@panel/componentes/Dialogo';
import { SegunConsulta } from '@panel/componentes/Estados';
import { Pestanas } from '@panel/componentes/Pestanas';
import { AvisoSinGuardar } from '@panel/componentes/SinGuardar';
import { Tarjeta } from '@panel/componentes/Tarjeta';
import { comoTexto, type Registro } from '@panel/formulario/campos';
import { hayCambios } from '@panel/util/cambios';
import { fechaCorta } from '@panel/util/formato';
import { Archive, ArrowUpRight, EyeOff, History, Plus, RotateCcw, Send } from 'lucide-react';
import { useState } from 'react';
import { useParams } from 'react-router';
import { direccionPublica, nombreDeAccion, SITIO, type Documento } from './documento';
import { comoLista, comoRegistro, EditorDeCampos } from './EditorDeCampos';
import { Estado } from './Estado';
import { ListaEditable } from './ListaEditable';
import { VistaPrevia } from './VistaPrevia';

const TITULO: CampoDelSitio = { clave: 'titulo', etiqueta: 'Título', tipo: 'texto' };
const DIRECCION: CampoDelSitio = {
  clave: 'ruta',
  etiqueta: 'Dirección',
  tipo: 'texto',
  ayuda: 'Si la cambias, los enlaces antiguos dejan de funcionar.',
};
const DESCRIPCION: CampoDelSitio = {
  clave: 'descripcion',
  etiqueta: 'Descripción',
  tipo: 'parrafo',
  ayuda: 'Es lo que se lee en los buscadores, y en el blog bajo el título.',
};

const definicionDe = (seccion: unknown) =>
  SECCIONES[comoRegistro(seccion)['tipo'] as TipoDeSeccion];

function Secciones({
  secciones,
  alCambiar,
}: {
  secciones: unknown[];
  alCambiar: (secciones: unknown[]) => void;
}) {
  const [eligiendo, setEligiendo] = useState(false);
  return (
    <Tarjeta titulo="Secciones" explica="Se muestran en este orden, de arriba hacia abajo.">
      <ListaEditable
        uno="sección"
        elementos={secciones}
        nombreDe={(seccion) =>
          comoTexto(comoRegistro(seccion)['titulo']) || definicionDe(seccion).nombre
        }
        detalleDe={(seccion) => definicionDe(seccion).nombre}
        alCambiar={alCambiar}
        agregar={(poner) => (
          <>
            <div>
              <Boton
                icono={Plus}
                onClick={() => {
                  setEligiendo(true);
                }}
              >
                Agregar sección
              </Boton>
            </div>
            {eligiendo && (
              <PanelLateral
                titulo="¿Qué quieres agregar?"
                alCerrar={() => {
                  setEligiendo(false);
                }}
              >
                <ul className="tipos-de-seccion">
                  {(Object.keys(SECCIONES) as TipoDeSeccion[]).map((tipo) => (
                    <li key={tipo}>
                      <button
                        type="button"
                        onClick={() => {
                          poner(seccionNueva(tipo));
                          setEligiendo(false);
                        }}
                      >
                        <b>{SECCIONES[tipo].nombre}</b>
                        <small>{SECCIONES[tipo].explica}</small>
                      </button>
                    </li>
                  ))}
                </ul>
              </PanelLateral>
            )}
          </>
        )}
      >
        {(seccion, alEditar) => (
          <EditorDeCampos
            campos={definicionDe(seccion).campos}
            valor={comoRegistro(seccion)}
            alCambiar={alEditar}
          />
        )}
      </ListaEditable>
    </Tarjeta>
  );
}

const borradorDe = ({ titulo, ruta, contenido }: Documento) => ({ titulo, ruta, contenido });

function Editor({ inicial }: { inicial: Documento }) {
  const [documento, setDocumento] = useState(inicial);
  const [borrador, setBorrador] = useState(() => borradorDe(inicial));
  const [abierto, setAbierto] = useState<'historial' | 'archivar' | null>(null);
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const { tipo, estado } = documento;
  const { titulo, ruta, contenido } = borrador;
  const esAjustes = tipo === 'ajustes';
  const esFija = esAjustes || documento.ruta === '/';
  const archivado = estado === 'archivado';
  const cambio = hayCambios(borradorDe(documento), borrador);
  const direccion = `/v1/sitio/${String(documento.id)}`;

  const cambiarContenido = (nuevo: Registro) => {
    setBorrador((antes) => ({ ...antes, contenido: nuevo }));
  };
  const usar = (respuesta: unknown) => {
    const nuevo = respuesta as Documento;
    setDocumento(nuevo);
    setBorrador(borradorDe(nuevo));
  };
  const guardar = async () => {
    const hecho = await enviar('modificar', direccion, {
      contenido,
      ...(titulo === documento.titulo ? {} : { titulo }),
      ...(ruta === documento.ruta ? {} : { ruta }),
    });
    if (hecho) usar(hecho.respuesta);
    return hecho !== null;
  };
  const cambiarEstado = async (accion: 'publicar' | 'retirar' | 'recuperar', aviso: string) => {
    if (cambio && accion === 'publicar' && !(await guardar())) return;
    const hecho = await enviar('crear', `${direccion}/estado`, { accion });
    if (hecho === null) return;
    usar(hecho.respuesta);
    avisar('bien', aviso);
  };
  const ocupado = enviando ? 'Guardando' : null;

  return (
    <>
      <AvisoSinGuardar hay={cambio} />
      <div className="editor-barra">
        <div className="editor-nombre">
          <h2>{esAjustes ? 'Menú, contacto y planes' : documento.titulo}</h2>
          <Estado estado={estado} />
        </div>
        <div className="editor-acciones">
          <Boton
            icono={History}
            nombre="Historial"
            variante="tenue"
            onClick={() => {
              setAbierto('historial');
            }}
          />
          {documento.publicado_en !== null && (
            <a
              className="boton boton-tenue boton-icono"
              href={`${SITIO}${direccionPublica(documento)}`}
              target="_blank"
              rel="noreferrer"
              aria-label="Ver en el sitio"
              title="Ver en el sitio"
            >
              <ArrowUpRight size={17} aria-hidden />
            </a>
          )}
          {!esFija && !archivado && documento.publicado_en !== null && (
            <Boton
              icono={EyeOff}
              nombre="Retirar del sitio"
              variante="tenue"
              motivo={ocupado ?? (cambio ? 'Guarda tus cambios primero' : null)}
              onClick={() => {
                void cambiarEstado('retirar', 'Ya no se ve en el sitio');
              }}
            />
          )}
          {!esFija && !archivado && (
            <Boton
              icono={Archive}
              nombre="Archivar"
              variante="tenue"
              motivo={ocupado ?? (cambio ? 'Guarda tus cambios primero' : null)}
              onClick={() => {
                setAbierto('archivar');
              }}
            />
          )}
          {archivado ? (
            <Boton
              icono={RotateCcw}
              variante="principal"
              motivo={ocupado}
              onClick={() => {
                void cambiarEstado('recuperar', 'Recuperado como borrador');
              }}
            >
              Recuperar
            </Boton>
          ) : (
            <>
              <Boton
                motivo={ocupado ?? (cambio ? null : 'No hay cambios por guardar')}
                onClick={() => {
                  void guardar().then((bien) => {
                    if (bien) avisar('bien', 'Borrador guardado');
                  });
                }}
              >
                Guardar borrador
              </Boton>
              <Boton
                icono={Send}
                variante="principal"
                motivo={
                  ocupado ??
                  (cambio || estado !== 'publicado' ? null : 'Lo que ves ya está publicado')
                }
                onClick={() => {
                  void cambiarEstado('publicar', 'Publicado en el sitio');
                }}
              >
                Publicar
              </Boton>
            </>
          )}
        </div>
      </div>
      <AvisoDeProblema problema={problema} />
      {Object.values(problema?.campos ?? {}).map((texto) => (
        <p key={texto} className="campo-error" role="alert">
          {texto}
        </p>
      ))}
      <div className="editor">
        <div className="editor-campos" inert={archivado}>
          {esAjustes ? (
            <Pestanas
              nombre="Partes del sitio"
              pestanas={CAMPOS_DE_AJUSTES.map((parte, i) => ({
                id: `parte-${String(i + 1)}`,
                nombre: parte.titulo,
                contenido: (
                  <EditorDeCampos
                    key={parte.titulo}
                    campos={parte.campos}
                    valor={contenido}
                    alCambiar={cambiarContenido}
                  />
                ),
              }))}
            />
          ) : (
            <>
              <Secciones
                secciones={comoLista(contenido['secciones'])}
                alCambiar={(secciones) => {
                  cambiarContenido({ ...contenido, secciones });
                }}
              />
              <Tarjeta titulo="Datos de la página">
                <div className="campos">
                  <EditorDeCampos
                    campos={esFija ? [TITULO] : [TITULO, DIRECCION]}
                    valor={{ titulo, ruta }}
                    alCambiar={(nuevo) => {
                      setBorrador((antes) => ({
                        ...antes,
                        titulo: comoTexto(nuevo['titulo']),
                        ruta: comoTexto(nuevo['ruta']),
                      }));
                    }}
                  />
                  <EditorDeCampos
                    campos={
                      tipo === 'articulo' ? [DESCRIPCION, ...CAMPOS_DE_ARTICULO] : [DESCRIPCION]
                    }
                    valor={contenido}
                    alCambiar={cambiarContenido}
                  />
                </div>
              </Tarjeta>
            </>
          )}
        </div>
        <VistaPrevia documento={tipo} titulo={titulo} contenido={contenido} />
      </div>
      {abierto === 'historial' && (
        <PanelLateral
          titulo="Historial"
          alCerrar={() => {
            setAbierto(null);
          }}
        >
          <ol className="notas">
            {documento.historial.map(({ id, accion, motivo, quien, creado_en }) => (
              <li key={id}>
                <b>{nombreDeAccion(accion)}</b>
                {motivo !== null && <p>{motivo}</p>}
                <small>
                  {quien ?? 'Carga inicial'}, {fechaCorta(creado_en)}
                </small>
              </li>
            ))}
          </ol>
        </PanelLateral>
      )}
      {abierto === 'archivar' && (
        <ConfirmarConMotivo
          titulo={`¿Archivar ${documento.titulo}?`}
          aceptar="Archivar"
          ruta={`${direccion}/estado`}
          datos={{ accion: 'archivar' }}
          alCerrar={() => {
            setAbierto(null);
          }}
          alTerminar={(respuesta) => {
            setAbierto(null);
            usar(respuesta);
            avisar('bien', 'Archivado');
          }}
        >
          Deja de verse en el sitio. Puedes recuperarlo cuando quieras.
        </ConfirmarConMotivo>
      )}
    </>
  );
}

export function EditorDeDocumento() {
  const { id = '' } = useParams();
  const consulta = useConsulta<Documento>('sitio', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="Contenido del sitio">
      {(documento) => <Editor key={documento.id} inicial={documento} />}
    </SegunConsulta>
  );
}
