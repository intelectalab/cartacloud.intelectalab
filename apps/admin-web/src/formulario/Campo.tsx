import { ImageUp, RotateCcw } from 'lucide-react';
import { useId, type ReactNode } from 'react';
import { CampoDeFecha } from '../componentes/Calendario';
import { Boton } from '../componentes/Boton';
import { Informacion } from '../componentes/Informacion';
import { conNinguno, ListaDesplegable } from '../componentes/ListaDesplegable';
import { useSesion } from '../estructura/sesion';
import { clases } from '../util/clases';
import { HORAS_DEL_DIA } from '../util/fechas';
import type { DefinicionDeCampo } from './campos';
import { EditorDeComponentes } from './EditorDeComponentes';
import { EditorDeEfectos } from './EditorDeEfectos';
import { EditorDeOpciones } from './EditorDeOpciones';
import { ElegirDeLaLista, ElegirVarios } from './ElegirVarios';
import { SelectorDeColor } from './SelectorDeColor';
import { SelectorDeImagen } from './SelectorDeImagen';

interface Propiedades {
  campo: DefinicionDeCampo;
  valor: string | boolean;
  error?: string | undefined;
  alCambiar: (valor: string | boolean) => void;
  relacion?: ReactNode;
  bloqueo?: string | undefined;
  alRestablecer?: (() => void) | undefined;
  sinOpcional?: boolean;
}

export function Campo({
  campo,
  valor,
  error,
  alCambiar,
  relacion,
  bloqueo,
  alRestablecer,
  sinOpcional = false,
}: Propiedades) {
  const id = useId();
  const { locales } = useSesion();
  const texto = typeof valor === 'string' ? valor : '';
  const comunes = {
    id,
    value: texto,
    disabled: bloqueo !== undefined,
    'aria-invalid': error !== undefined || undefined,
    'aria-describedby': error === undefined ? undefined : `${id}-error`,
    'aria-required': campo.obligatorio,
  };

  const control = () => {
    switch (campo.tipo) {
      case 'interruptor':
        return (
          <button
            id={id}
            type="button"
            role="switch"
            className="interruptor"
            disabled={bloqueo !== undefined}
            aria-checked={valor === true}
            onClick={() => {
              alCambiar(valor !== true);
            }}
          >
            <i aria-hidden />
            <span>{valor === true ? 'Encendido' : 'Apagado'}</span>
          </button>
        );
      case 'parrafo':
        return (
          <textarea
            {...comunes}
            rows={4}
            maxLength={campo.maximo}
            onChange={(evento) => {
              alCambiar(evento.target.value);
            }}
          />
        );
      case 'lista':
        return (
          <ListaDesplegable
            id={id}
            nombre={campo.etiqueta}
            valor={texto === '' ? null : texto}
            opciones={conNinguno(campo.opciones, campo.obligatorio !== true && texto !== '')}
            invalida={error !== undefined}
            alElegir={alCambiar}
          />
        );
      case 'fecha':
        return (
          <CampoDeFecha
            id={id}
            nombre={campo.etiqueta}
            valor={texto === '' ? null : texto}
            invalido={error !== undefined}
            alElegir={alCambiar}
          />
        );
      case 'fecha_hora': {
        const [dia = '', hora = ''] = texto.split('T');
        return (
          <div className="fecha-y-hora">
            <CampoDeFecha
              id={id}
              nombre={campo.etiqueta}
              valor={dia === '' ? null : dia}
              invalido={error !== undefined}
              alElegir={(nuevo) => {
                alCambiar(`${nuevo}T${hora}`);
              }}
            />
            <ListaDesplegable
              nombre={`Hora de ${campo.etiqueta.toLowerCase()}`}
              sinElegir="Hora"
              valor={hora === '' ? null : hora}
              opciones={HORAS_DEL_DIA}
              invalida={error !== undefined}
              alElegir={(nueva) => {
                alCambiar(`${dia}T${nueva}`);
              }}
            />
          </div>
        );
      }
      case 'color':
        return (
          <SelectorDeColor id={id} nombre={campo.etiqueta} valor={texto} alCambiar={alCambiar} />
        );
      case 'imagen':
        return (
          <SelectorDeImagen
            id={id}
            nombre={campo.etiqueta}
            icono={ImageUp}
            valor={texto}
            alCambiar={alCambiar}
          />
        );
      case 'local':
        return (
          <ListaDesplegable
            id={id}
            nombre={campo.etiqueta}
            valor={texto}
            opciones={[
              { valor: '', nombre: campo.ninguno },
              ...locales.map((local) => ({ valor: local.id, nombre: local.nombre })),
            ]}
            invalida={error !== undefined}
            alElegir={alCambiar}
          />
        );
      case 'opciones':
        return <EditorDeOpciones id={id} valor={texto} alCambiar={alCambiar} />;
      case 'componentes':
        return <EditorDeComponentes id={id} valor={texto} alCambiar={alCambiar} />;
      case 'efectos':
        return <EditorDeEfectos valor={texto} alCambiar={alCambiar} />;
      case 'varios':
        return (
          <ElegirVarios
            id={id}
            nombre={campo.etiqueta}
            valor={texto}
            opciones={campo.opciones}
            alCambiar={alCambiar}
          />
        );
      case 'de_la_lista':
        return (
          <ElegirDeLaLista
            id={id}
            nombre={campo.etiqueta}
            valor={texto}
            recurso={campo.recurso}
            alCambiar={alCambiar}
          />
        );
      case 'relacion':
        return relacion;
      default: {
        const unidad = 'unidad' in campo ? campo.unidad : undefined;
        return (
          <div className="entrada">
            <input
              {...comunes}
              type="text"
              autoComplete="off"
              inputMode={
                campo.tipo === 'texto' ? 'text' : campo.tipo === 'entero' ? 'numeric' : 'decimal'
              }
              maxLength={campo.tipo === 'texto' ? campo.maximo : undefined}
              onChange={(evento) => {
                alCambiar(evento.target.value);
              }}
            />
            {unidad !== undefined && <span>{unidad}</span>}
          </div>
        );
      }
    }
  };

  return (
    <div className={clases('campo', campo.mitad && 'campo-mitad')}>
      <div className="campo-nombre">
        <label htmlFor={id}>{campo.etiqueta}</label>
        {bloqueo !== undefined && <small>{bloqueo}</small>}
        {!sinOpcional &&
          !campo.obligatorio &&
          campo.tipo !== 'interruptor' &&
          campo.tipo !== 'local' &&
          alRestablecer === undefined && <small>Opcional</small>}
        {campo.ayuda !== undefined && (
          <Informacion sobre={campo.etiqueta}>{campo.ayuda}</Informacion>
        )}
        {alRestablecer && (
          <span className="distinto">
            Distinto al de fábrica
            <Boton
              icono={RotateCcw}
              nombre={`Restablecer ${campo.etiqueta.toLowerCase()}`}
              variante="tenue"
              onClick={alRestablecer}
            />
          </span>
        )}
      </div>
      {control()}
      {error !== undefined && (
        <p id={`${id}-error`} className="campo-error" role="alert">
          {error}
        </p>
      )}
    </div>
  );
}
