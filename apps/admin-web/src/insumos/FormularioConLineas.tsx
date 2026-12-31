import { useId, useState, type SubmitEvent } from 'react';
import { useEnvio } from '../api/contexto';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { PanelLateral } from '../componentes/Dialogo';
import { ConfirmarDescarte } from '../componentes/SinGuardar';
import { Campo } from '../formulario/Campo';
import {
  desdeBorrador,
  type Borrador,
  type DefinicionDeCampo,
  type Errores,
  type Registro,
} from '../formulario/campos';
import { Relacion } from '../recursos/Relacion';
import { hayCambios } from '../util/cambios';
import { useInsumos } from './consultas';
import { EditorDeLineas } from './EditorDeLineas';
import { leerLineas, type CampoDeLinea, type Linea } from './lineas';
import type { Insumo } from './tipos';

export function FormularioConLineas({
  titulo,
  campos: camposDe,
  inicial,
  camposDeLinea: camposDeLineaDe,
  lineasIniciales,
  agregar,
  acepta = () => true,
  despues: definidosDespues = [],
  metodo = 'crear',
  ruta,
  cuerpoDe,
  aviso,
  alCerrar,
  alTerminar,
}: {
  titulo: string;
  campos: (borrador: Borrador) => readonly DefinicionDeCampo[];
  inicial: Borrador;
  camposDeLinea: (borrador: Borrador) => readonly CampoDeLinea[];
  lineasIniciales: readonly Linea[];
  agregar: string;
  acepta?: (insumo: Insumo) => boolean;
  despues?: readonly DefinicionDeCampo[] | ((borrador: Borrador) => readonly DefinicionDeCampo[]);
  metodo?: 'crear' | 'modificar';
  ruta: string;
  cuerpoDe: (valores: Registro, filas: Record<string, number>[]) => unknown;
  aviso: string;
  alCerrar: () => void;
  alTerminar: (respuesta: unknown) => void;
}) {
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const id = useId();
  const { consulta, activos } = useInsumos();
  const [borrador, setBorrador] = useState(inicial);
  const [lineas, setLineas] = useState<readonly Linea[]>(lineasIniciales);
  const [errores, setErrores] = useState<Errores>({});
  const [errorDeLinea, setErrorDeLinea] = useState<{ linea: number; texto: string } | null>(null);
  const [descartar, setDescartar] = useState(false);
  const insumos = activos.filter(acepta);
  const campos = camposDe(borrador);
  const despues =
    typeof definidosDespues === 'function' ? definidosDespues(borrador) : definidosDespues;
  const camposDeLinea = camposDeLineaDe(borrador);
  const cambio =
    hayCambios(inicial, borrador) || JSON.stringify(lineas) !== JSON.stringify(lineasIniciales);
  const motivo = enviando ? 'Guardando' : cambio ? null : 'Todavía no cambiaste nada';

  const guardar = async (evento: SubmitEvent) => {
    evento.preventDefault();
    if (motivo !== null) return;
    const { valores, errores: hallados } = desdeBorrador([...campos, ...despues], borrador);
    const leidas = leerLineas(camposDeLinea, lineas, insumos);
    setErrores(hallados);
    setErrorDeLinea(leidas.error ?? null);
    if (Object.keys(hallados).length > 0 || leidas.filas === undefined) return;
    const hecho = await enviar(metodo, ruta, cuerpoDe(valores, leidas.filas));
    if (hecho === null) return;
    avisar('bien', aviso);
    alTerminar(hecho.respuesta);
  };
  const cerrar = () => {
    if (cambio) setDescartar(true);
    else alCerrar();
  };
  const [deLaLinea] = Object.entries(problema?.campos ?? {}).flatMap(([clave, texto]) => {
    const lugar = /^[a-z]+\.(\d+)\./.exec(clave)?.[1];
    return lugar === undefined ? [] : [{ linea: Number(lugar), texto }];
  });

  const dibujar = (campo: DefinicionDeCampo) => {
    const valor = borrador[campo.clave] ?? '';
    const error = errores[campo.clave] ?? problema?.campos[campo.clave];
    const alCambiar = (nuevo: string | boolean) => {
      setBorrador((antes) => ({ ...antes, [campo.clave]: nuevo }));
      setErrores(({ [campo.clave]: _corregido, ...resto }) => resto);
    };
    return (
      <Campo
        key={campo.clave}
        campo={campo}
        valor={valor}
        error={error}
        alCambiar={alCambiar}
        relacion={
          campo.tipo === 'relacion' && (
            <Relacion
              recurso={campo.recurso}
              nombre={campo.etiqueta}
              valor={String(valor)}
              invalida={error !== undefined}
              version={0}
              alElegir={alCambiar}
            />
          )
        }
      />
    );
  };

  return (
    <>
      <PanelLateral
        titulo={titulo}
        alCerrar={cerrar}
        pie={
          <>
            <Boton onClick={cerrar}>Cancelar</Boton>
            <Boton
              variante="principal"
              motivo={motivo}
              onClick={() => {
                document.querySelector<HTMLFormElement>(`[id="${id}"]`)?.requestSubmit();
              }}
            >
              Guardar
            </Boton>
          </>
        }
      >
        <form
          id={id}
          className="campos"
          noValidate
          onSubmit={(evento) => {
            void guardar(evento);
          }}
        >
          <AvisoDeProblema problema={problema} />
          {campos.map(dibujar)}
          <EditorDeLineas
            campos={camposDeLinea}
            lineas={lineas}
            insumos={insumos}
            cargando={consulta.tipo === 'cargando'}
            agregar={agregar}
            error={errorDeLinea ?? deLaLinea ?? null}
            alCambiar={(nuevas) => {
              setLineas(nuevas);
              setErrorDeLinea(null);
            }}
          />
          {despues.map(dibujar)}
        </form>
      </PanelLateral>
      {descartar && (
        <ConfirmarDescarte
          alDescartar={alCerrar}
          alSeguir={() => {
            setDescartar(false);
          }}
        />
      )}
    </>
  );
}
