import { useId, useState, type ReactNode, type SubmitEvent } from 'react';
import { useEnvio } from '../api/contexto';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { PanelLateral } from '../componentes/Dialogo';
import { ConfirmarDescarte } from '../componentes/SinGuardar';
import { Relacion } from '../recursos/Relacion';
import { hayCambios } from '../util/cambios';
import { Campo } from './Campo';
import {
  aBorrador,
  desdeBorrador,
  errorDelCampo,
  type Borrador,
  type DefinicionDeCampo,
  type Errores,
  type Registro,
} from './campos';

export function FormularioCorto({
  titulo,
  campos: definidos,
  inicial = {},
  metodo = 'crear',
  ruta,
  hecho,
  guardar: textoDeGuardar = 'Guardar',
  sinCambios = false,
  cuerpoDe = (valores) => valores,
  alElegir,
  children,
  alCerrar,
  alTerminar,
}: {
  titulo: string;
  campos: readonly DefinicionDeCampo[] | ((borrador: Borrador) => readonly DefinicionDeCampo[]);
  inicial?: Registro;
  metodo?: 'crear' | 'modificar';
  ruta: string;
  hecho: string;
  guardar?: string;
  sinCambios?: boolean;
  cuerpoDe?: (valores: Registro) => Registro;
  alElegir?: (clave: string, valor: string | boolean) => Borrador;
  children?: ReactNode;
  alCerrar: () => void;
  alTerminar: (respuesta: unknown) => void;
}) {
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const id = useId();
  const camposDe = (borrador: Borrador) =>
    typeof definidos === 'function' ? definidos(borrador) : definidos;
  const [original] = useState<Borrador>(() => aBorrador(camposDe(inicial as Borrador), inicial));
  const [borrador, setBorrador] = useState(original);
  const [errores, setErrores] = useState<Errores>({});
  const [descartar, setDescartar] = useState(false);
  const campos = camposDe(borrador);
  const cambio = hayCambios(original, borrador);
  const motivo = enviando ? 'Guardando' : cambio || sinCambios ? null : 'Todavía no cambiaste nada';

  const guardar = async (evento: SubmitEvent) => {
    evento.preventDefault();
    if (motivo !== null) return;
    const leido = desdeBorrador(campos, borrador);
    setErrores(leido.errores);
    if (Object.keys(leido.errores).length > 0) return;
    const enviado = await enviar(metodo, ruta, cuerpoDe(leido.valores));
    if (enviado === null) return;
    avisar('bien', hecho);
    alTerminar(enviado.respuesta);
  };
  const cerrar = () => {
    if (cambio) setDescartar(true);
    else alCerrar();
  };

  return (
    <>
      <PanelLateral
        titulo={titulo}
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
              {textoDeGuardar}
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
          {children}
          {campos.map((campo) => {
            const valor = borrador[campo.clave] ?? '';
            const error = errores[campo.clave] ?? errorDelCampo(problema?.campos, campo.clave);
            const alCambiar = (nuevo: string | boolean) => {
              setBorrador((antes) => ({
                ...antes,
                [campo.clave]: nuevo,
                ...alElegir?.(campo.clave, nuevo),
              }));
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
                      valor={typeof valor === 'string' ? valor : ''}
                      invalida={error !== undefined}
                      version={0}
                      opcional={campo.obligatorio !== true}
                      acepta={(fila) => campo.acepta?.(fila, inicial) ?? true}
                      alElegir={alCambiar}
                    />
                  )
                }
              />
            );
          })}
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
