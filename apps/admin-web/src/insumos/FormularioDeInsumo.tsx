import { useId, useState, type SubmitEvent } from 'react';
import { useEnvio } from '../api/contexto';
import { AvisoDeProblema } from '../componentes/AvisoDeProblema';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { PanelLateral } from '../componentes/Dialogo';
import { ListaDesplegable } from '../componentes/ListaDesplegable';
import { Campo } from '../formulario/Campo';
import {
  desdeBorrador,
  type Borrador,
  type DefinicionDeCampo,
  type Errores,
} from '../formulario/campos';
import { useInsumos } from './consultas';
import type { Insumo } from './tipos';

const INSUMO = {
  clave: 'insumo_id',
  tipo: 'relacion',
  recurso: 'insumos',
  obligatorio: true,
} as const;

export function FormularioDeInsumo({
  titulo,
  etiqueta,
  campos: camposDe,
  acepta = () => true,
  sinOpciones = 'Todavía no hay insumos',
  ruta,
  local,
  aviso,
  alCerrar,
  alTerminar,
}: {
  titulo: string;
  etiqueta: string;
  campos: (borrador: Borrador, unidad: string) => readonly DefinicionDeCampo[];
  acepta?: (insumo: Insumo) => boolean;
  sinOpciones?: string;
  ruta: string;
  local: string;
  aviso: string;
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const id = useId();
  const { consulta, activos } = useInsumos();
  const [borrador, setBorrador] = useState<Borrador>({});
  const [errores, setErrores] = useState<Errores>({});
  const elegido = activos.find((uno) => String(uno.id) === borrador['insumo_id']);
  const campos: readonly DefinicionDeCampo[] = [
    { ...INSUMO, etiqueta },
    ...camposDe(borrador, elegido?.unidad_consumo ?? ''),
  ];

  const guardar = async (evento: SubmitEvent) => {
    evento.preventDefault();
    if (enviando) return;
    const { valores, errores: hallados } = desdeBorrador(campos, borrador);
    setErrores(hallados);
    if (Object.keys(hallados).length > 0) return;
    if (!(await enviar('crear', ruta, { ...valores, local_id: Number(local) }))) return;
    avisar('bien', aviso);
    alTerminar();
  };

  return (
    <PanelLateral
      titulo={titulo}
      alCerrar={alCerrar}
      pie={
        <>
          <Boton onClick={alCerrar}>Cancelar</Boton>
          <Boton
            variante="principal"
            motivo={enviando ? 'Guardando' : null}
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
          const error = errores[campo.clave] ?? problema?.campos[campo.clave];
          const valor = borrador[campo.clave] ?? '';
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
                  <ListaDesplegable
                    nombre={etiqueta}
                    valor={valor === '' ? null : String(valor)}
                    invalida={error !== undefined}
                    sinOpciones={consulta.tipo === 'cargando' ? 'Cargando' : sinOpciones}
                    opciones={activos
                      .filter(acepta)
                      .map((uno) => ({ valor: String(uno.id), nombre: uno.nombre }))}
                    alElegir={alCambiar}
                  />
                )
              }
            />
          );
        })}
      </form>
    </PanelLateral>
  );
}
