import { useId, useState, type SubmitEvent } from 'react';
import { useRutaLista, useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { Boton } from '../componentes/Boton';
import { PanelLateral } from '../componentes/Dialogo';
import { ConfirmarDescarte } from '../componentes/SinGuardar';
import { useFiltros } from '../estructura/filtros';
import {
  aBorrador,
  desdeBorrador,
  errorDelCampo,
  type Borrador,
  type DefinicionDeCampo,
  type Errores,
  type Registro,
} from '../formulario/campos';
import { Campo } from '../formulario/Campo';
import { hayCambios } from '../util/cambios';
import { nombreDe, nuevo, RECURSOS, type Fila, type NombreDeRecurso } from './recursos';
import { Relacion } from './Relacion';
import { NO_DISPONIBLE } from './textos';

export function FormularioDeRecurso({
  recurso: nombre,
  fila,
  previos = {},
  rutaDeCreacion,
  alCerrar,
  alGuardar,
}: {
  recurso: NombreDeRecurso;
  fila?: Fila;
  previos?: Registro;
  rutaDeCreacion?: string;
  alCerrar: () => void;
  alGuardar: (id?: number | string) => void;
}) {
  const recurso = RECURSOS[nombre];
  const campos = recurso.campos.filter(
    ({ solo }) => solo === undefined || solo === (fila === undefined ? 'crear' : 'editar'),
  );
  const bloqueoDe = ({ bloqueo }: DefinicionDeCampo) =>
    bloqueo !== undefined && fila?.[bloqueo.si] === true ? bloqueo.motivo : undefined;
  const lista = useRutaLista(recurso.ruta);
  const { local } = useFiltros();
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const id = useId();
  const [inicial] = useState<Borrador>(() => aBorrador(campos, fila ?? previos));
  const [borrador, setBorrador] = useState(inicial);
  const [errores, setErrores] = useState<Errores>({});
  const [descartar, setDescartar] = useState(false);
  const [creando, setCreando] = useState<NombreDeRecurso | null>(null);
  const [version, setVersion] = useState(0);
  const cambio = hayCambios(inicial, borrador);
  const faltaLocal = recurso.porLocal === true && fila === undefined && local === null;

  const motivo = !lista
    ? NO_DISPONIBLE
    : faltaLocal
      ? 'Elige un local en la barra de arriba'
      : enviando
        ? 'Guardando'
        : cambio
          ? null
          : 'Todavía no cambiaste nada';

  const guardar = async (evento: SubmitEvent) => {
    evento.preventDefault();
    if (motivo !== null) return;
    const leido = desdeBorrador(
      campos.filter((campo) => bloqueoDe(campo) === undefined),
      borrador,
    );
    setErrores(leido.errores);
    if (Object.keys(leido.errores).length > 0) return;
    const { ruta } = RUTAS[recurso.ruta];
    const cuerpo = {
      ...leido.valores,
      ...(recurso.porLocal && fila === undefined ? { local_id: Number(local) } : {}),
    };
    const hecho = await (fila === undefined
      ? enviar('crear', rutaDeCreacion ?? ruta, cuerpo)
      : enviar('modificar', `${ruta}/${encodeURIComponent(fila.id)}`, cuerpo));
    if (hecho === null) return;
    avisar(
      'bien',
      recurso.guardado ?? `Se guardó ${nombreDe(recurso, { ...fila, ...leido.valores })}.`,
    );
    alGuardar((hecho.respuesta as Partial<Fila> | undefined)?.id);
  };

  const cerrar = () => {
    if (cambio) setDescartar(true);
    else alCerrar();
  };

  return (
    <>
      <PanelLateral
        titulo={fila === undefined ? nuevo(recurso) : `Editar ${nombreDe(recurso, fila)}`}
        alCerrar={cerrar}
        pie={
          <>
            <Boton onClick={cerrar}>Cancelar</Boton>
            <button type="submit" form={id} hidden aria-hidden tabIndex={-1} />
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
          {campos.map((campo) => {
            const valor = borrador[campo.clave] ?? '';
            const error = errores[campo.clave] ?? errorDelCampo(problema?.campos, campo.clave);
            const alCambiar = (nuevoValor: string | boolean) => {
              setBorrador((anterior) => ({ ...anterior, [campo.clave]: nuevoValor }));
              setErrores(({ [campo.clave]: _corregido, ...resto }) => resto);
            };
            return (
              <Campo
                key={campo.clave}
                campo={campo}
                valor={valor}
                error={error}
                bloqueo={bloqueoDe(campo)}
                alCambiar={alCambiar}
                relacion={
                  campo.tipo === 'relacion' && (
                    <Relacion
                      recurso={campo.recurso}
                      nombre={campo.etiqueta}
                      valor={typeof valor === 'string' ? valor : ''}
                      invalida={error !== undefined}
                      version={version}
                      opcional={campo.obligatorio !== true}
                      acepta={(otra) => campo.acepta?.(otra, fila ?? {}) ?? true}
                      alElegir={alCambiar}
                      alCrear={
                        campo.sinCrear
                          ? undefined
                          : () => {
                              setCreando(campo.recurso);
                            }
                      }
                    />
                  )
                }
              />
            );
          })}
        </form>
      </PanelLateral>
      {creando !== null && (
        <FormularioDeRecurso
          recurso={creando}
          alCerrar={() => {
            setCreando(null);
          }}
          alGuardar={() => {
            setCreando(null);
            setVersion(version + 1);
          }}
        />
      )}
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
