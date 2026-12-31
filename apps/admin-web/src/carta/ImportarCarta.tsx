import { CircleCheck, Download, FileSpreadsheet, Upload } from 'lucide-react';
import { useId, useState } from 'react';
import { useNavigate } from 'react-router';
import { comoProblema, useApi, useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { guardarArchivo } from '../componentes/Descargar';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { useConFiltros } from '../estructura/filtros';

interface ErrorDeFila {
  hoja: string;
  fila: number | null;
  columna: string | null;
  mensaje: string;
}

interface Revision {
  platos: number;
  categorias: number;
  grupos: number;
  errores: ErrorDeFila[];
}

const EXCEL = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
const PESO_MAXIMO = 2 * 1024 * 1024;
const { ruta: RUTA } = RUTAS.importacionDeCarta;

const enBase64 = (archivo: File) =>
  new Promise<string>((resolver, rechazar) => {
    const lector = new FileReader();
    lector.onload = () => {
      resolver(typeof lector.result === 'string' ? (lector.result.split(',')[1] ?? '') : '');
    };
    lector.onerror = () => {
      rechazar(new Error('No se pudo leer el archivo'));
    };
    lector.readAsDataURL(archivo);
  });

const deBase64 = (texto: string) =>
  new Blob([Uint8Array.from(atob(texto), (letra) => letra.charCodeAt(0))], { type: EXCEL });

const cuantos = (cantidad: number, uno: string, varios: string) =>
  `${String(cantidad)} ${cantidad === 1 ? uno : varios}`;

function Revisado({
  revision,
  enviando,
  alGuardar,
}: {
  revision: Revision;
  enviando: boolean;
  alGuardar: () => void;
}) {
  const { platos, categorias, grupos, errores } = revision;
  if (errores.length > 0) {
    return (
      <>
        <p role="alert">
          {errores.length === 1 ? 'Hay 1 dato' : `Hay ${String(errores.length)} datos`} por
          corregir. Todavía no se guardó nada: corrige tu archivo y vuelve a subirlo.
        </p>
        <TablaCompleta<ErrorDeFila>
          nombre="datos por corregir"
          consulta={{ tipo: 'lista', datos: errores, recargar: () => undefined }}
          filasDe={errores}
          vacia="Todo está bien"
          claveDe={({ hoja, fila, columna, mensaje }) => [hoja, fila, columna, mensaje].join('|')}
          columnas={[
            { id: 'hoja', titulo: 'Hoja', valor: ({ hoja }) => hoja },
            { id: 'fila', titulo: 'Fila', numerica: true, valor: ({ fila }) => fila },
            { id: 'columna', titulo: 'Columna', valor: ({ columna }) => columna },
            { id: 'mensaje', titulo: 'Qué corregir', valor: ({ mensaje }) => mensaje },
          ]}
        />
      </>
    );
  }
  return (
    <div className="importacion-lista">
      <CircleCheck size={22} aria-hidden />
      <p role="status">
        Todo está bien. Se agregarán {cuantos(platos, 'plato', 'platos')},{' '}
        {cuantos(categorias, 'categoría nueva', 'categorías nuevas')} y{' '}
        {cuantos(grupos, 'grupo de opciones nuevo', 'grupos de opciones nuevos')}.
      </p>
      <Boton variante="principal" motivo={enviando ? 'Guardando' : null} onClick={alGuardar}>
        Guardar la carta
      </Boton>
    </div>
  );
}

export function ImportarCarta() {
  const { cliente } = useApi();
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const navegar = useNavigate();
  const conFiltros = useConFiltros();
  const id = useId();
  const [bajando, setBajando] = useState(false);
  const [elegido, setElegido] = useState<{ nombre: string; archivo: string } | null>(null);
  const [revision, setRevision] = useState<Revision | null>(null);
  const [error, setError] = useState<string | null>(null);

  const bajar = async () => {
    setBajando(true);
    try {
      const { nombre, contenido_base64 } = await cliente.leer<{
        nombre: string;
        contenido_base64: string;
      }>(`${RUTA}/plantilla`);
      guardarArchivo(deBase64(contenido_base64), nombre);
    } catch (motivo) {
      avisar('mal', comoProblema(motivo).detalle);
    } finally {
      setBajando(false);
    }
  };
  const revisar = async (subido: File | undefined) => {
    if (subido === undefined) return;
    setRevision(null);
    setElegido(null);
    if (!/\.xlsx$/i.test(subido.name) || subido.size > PESO_MAXIMO) {
      setError('Usa un archivo de Excel (.xlsx) de hasta 2 MB.');
      return;
    }
    setError(null);
    const archivo = await enBase64(subido);
    const hecho = await enviar('crear', `${RUTA}/revision`, { archivo });
    if (hecho === null) return;
    setElegido({ nombre: subido.name, archivo });
    setRevision(hecho.respuesta as Revision);
  };
  const guardar = async () => {
    if (elegido === null) return;
    if ((await enviar('crear', RUTA, { archivo: elegido.archivo })) === null) return;
    avisar('bien', 'Tu carta quedó guardada.');
    void navegar(conFiltros('/carta/platos'));
  };
  return (
    <div className="importacion">
      <ol className="renglones">
        <li>
          <span className="renglon-icono">
            <FileSpreadsheet size={19} aria-hidden />
          </span>
          <span className="recortado">
            Descarga la plantilla
            <small>Escribe tus platos, precios y opciones en Excel.</small>
          </span>
          <Boton
            icono={Download}
            motivo={bajando ? 'Preparando' : null}
            onClick={() => {
              void bajar();
            }}
          >
            Descargar
          </Boton>
        </li>
        <li>
          <span className="renglon-icono">
            <Upload size={19} aria-hidden />
          </span>
          <span className="recortado">
            Sube tu archivo
            <small>{elegido?.nombre ?? 'Lo revisamos antes de guardar.'}</small>
          </span>
          <span className="subir">
            <label className="boton boton-secundario" htmlFor={id}>
              <Upload size={17} aria-hidden />
              {enviando && revision === null ? 'Revisando' : 'Elegir archivo'}
            </label>
            <input
              id={id}
              type="file"
              className="solo-lector"
              accept=".xlsx"
              disabled={enviando}
              onChange={(evento) => {
                void revisar(evento.target.files?.[0]);
                evento.target.value = '';
              }}
            />
          </span>
        </li>
      </ol>
      {error !== null && (
        <p className="campo-error" role="alert">
          {error}
        </p>
      )}
      <AvisoDeProblema problema={problema} />
      {revision !== null && (
        <Revisado
          revision={revision}
          enviando={enviando}
          alGuardar={() => {
            void guardar();
          }}
        />
      )}
    </div>
  );
}
