import { RotateCcw } from 'lucide-react';
import { useMemo, useState, type ReactNode, type SubmitEvent } from 'react';
import { useConsulta, useEnvio, useRutaLista } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { Boton } from '../componentes/Boton';
import { Cargando, ErrorDeCarga } from '../componentes/Estados';
import { Informacion } from '../componentes/Informacion';
import { AvisoSinGuardar } from '../componentes/SinGuardar';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { useMarca } from '../marca/contexto';
import { conVocabulario } from '../marca/vocabulario';
import { NO_DISPONIBLE } from '../recursos/textos';
import { hayCambios } from '../util/cambios';
import {
  aBorrador,
  desdeBorrador,
  type Borrador,
  type DefinicionDeCampo,
  type Errores,
  type Registro,
} from './campos';
import { Campo } from './Campo';

export interface Seccion {
  id: string;
  titulo: string;
  explica: string;
  ruta: 'configuracion' | 'personalizacion';
  campos: readonly DefinicionDeCampo[];
  fabrica?: Registro;
  porLocal?: boolean;
  extra?: (
    borrador: Borrador,
    cambiar: (clave: string, valor: string | boolean) => void,
  ) => ReactNode;
}

function Editor({
  seccion,
  guardado,
  alGuardar,
}: {
  seccion: Seccion;
  guardado: Registro;
  alGuardar: () => void;
}) {
  const { campos, fabrica, titulo, explica, porLocal, extra } = seccion;
  const inicial = useMemo(() => aBorrador(campos, guardado), [campos, guardado]);
  const deFabrica = useMemo(() => (fabrica ? aBorrador(campos, fabrica) : null), [campos, fabrica]);
  const [borrador, setBorrador] = useState(inicial);
  const [errores, setErrores] = useState<Errores>({});
  const lista = useRutaLista(seccion.ruta);
  const { local } = useFiltros();
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const sesion = useSesion();
  const { marca } = useMarca();
  const cambio = hayCambios(inicial, borrador);

  const cambiar = (clave: string, valor: string | boolean) => {
    setBorrador((anterior) => ({ ...anterior, [clave]: valor }));
    setErrores(({ [clave]: _corregido, ...resto }) => resto);
  };
  const esDistinto = (clave: string) =>
    deFabrica !== null && deFabrica[clave] !== borrador[clave] && fabrica?.[clave] !== undefined;
  const motivo = !lista
    ? NO_DISPONIBLE
    : porLocal && local === null
      ? 'Elige un local en la barra de arriba'
      : enviando
        ? 'Guardando'
        : cambio
          ? null
          : 'Todavía no cambiaste nada';

  const guardar = async (evento: SubmitEvent) => {
    evento.preventDefault();
    if (motivo !== null) return;
    const leido = desdeBorrador(campos, borrador);
    setErrores(leido.errores);
    if (Object.keys(leido.errores).length > 0) return;
    const valores = Object.fromEntries(
      campos.map(({ clave, tipo }) => [
        clave,
        tipo === 'imagen' && leido.valores[clave] === fabrica?.[clave]
          ? null
          : leido.valores[clave],
      ]),
    );
    const cuerpo = { ...valores, ...(porLocal ? { local_id: Number(local) } : {}) };
    if (!(await enviar('modificar', `${RUTAS[seccion.ruta].ruta}/${seccion.id}`, cuerpo))) return;
    avisar('bien', `Se guardó ${titulo}.`);
    alGuardar();
    sesion.recargar();
  };

  return (
    <form
      className="tarjeta seccion"
      noValidate
      onSubmit={(evento) => {
        void guardar(evento);
      }}
    >
      <header className="tarjeta-cabeza">
        <h2>{titulo}</h2>
        <Informacion sobre={titulo}>{conVocabulario(explica, marca.trato)}</Informacion>
      </header>
      <div className={extra ? 'tarjeta-cuerpo con-extra' : 'tarjeta-cuerpo'}>
        <div className="campos">
          <AvisoDeProblema problema={problema} />
          {campos.map((campo) => (
            <Campo
              key={campo.clave}
              campo={campo}
              valor={borrador[campo.clave] ?? ''}
              error={errores[campo.clave] ?? problema?.campos[campo.clave]}
              alCambiar={(valor) => {
                cambiar(campo.clave, valor);
              }}
              alRestablecer={
                esDistinto(campo.clave)
                  ? () => {
                      cambiar(campo.clave, deFabrica?.[campo.clave] ?? '');
                    }
                  : undefined
              }
            />
          ))}
        </div>
        {extra && <div className="extra">{extra(borrador, cambiar)}</div>}
      </div>
      <footer className="seccion-pie">
        {deFabrica !== null && (
          <Boton
            icono={RotateCcw}
            variante="tenue"
            motivo={
              campos.some(({ clave }) => esDistinto(clave))
                ? null
                : 'Ya tienes los valores de fábrica'
            }
            onClick={() => {
              setBorrador((anterior) => ({
                ...anterior,
                ...Object.fromEntries(
                  Object.entries(deFabrica).filter(([clave]) => fabrica?.[clave] !== undefined),
                ),
              }));
              setErrores({});
            }}
          >
            Restablecer sección
          </Boton>
        )}
        <span className="seccion-estado" role="status">
          {cambio ? 'Hay cambios sin guardar' : ''}
        </span>
        <Boton type="submit" variante="principal" motivo={motivo}>
          Guardar cambios
        </Boton>
      </footer>
      <AvisoSinGuardar hay={cambio} />
    </form>
  );
}

const NADA: Registro = {};

export function SeccionDeCampos({ seccion }: { seccion: Seccion }) {
  const { local } = useFiltros();
  const consulta = useConsulta<Registro>(
    seccion.ruta,
    { local_id: seccion.porLocal ? local : null },
    seccion.id,
  );
  if (consulta.tipo === 'cargando') {
    return (
      <section className="tarjeta">
        <Cargando />
      </section>
    );
  }
  if (consulta.tipo === 'error') {
    return (
      <section className="tarjeta">
        <ErrorDeCarga problema={consulta.problema} reintentar={consulta.reintentar} />
      </section>
    );
  }
  const datos = consulta.tipo === 'lista' ? consulta.datos : NADA;
  const guardado = {
    ...datos,
    ...Object.fromEntries(
      Object.entries(seccion.fabrica ?? NADA).map(([clave, valor]) => [
        clave,
        datos[clave] ?? valor,
      ]),
    ),
  };
  return (
    <Editor
      key={JSON.stringify(guardado)}
      seccion={seccion}
      guardado={guardado}
      alGuardar={() => {
        if (consulta.tipo === 'lista') consulta.recargar();
      }}
    />
  );
}
