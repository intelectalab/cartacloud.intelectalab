import { ICONOS, elementoNuevo, type CampoDelSitio } from '@cartacloud/contenido-sitio';
import { Boton } from '@panel/componentes/Boton';
import { Informacion } from '@panel/componentes/Informacion';
import { Campo } from '@panel/formulario/Campo';
import {
  aEntero,
  comoTexto,
  deEntero,
  type DefinicionDeCampo,
  type Registro,
} from '@panel/formulario/campos';
import { SelectorDeImagen } from '@panel/formulario/SelectorDeImagen';
import { FIGURAS } from '@sitio/iconos';
import { ImageUp, Plus, Trash2 } from 'lucide-react';
import { useId, useState } from 'react';
import { ListaEditable } from './ListaEditable';

const esRegistro = (valor: unknown): valor is Registro =>
  typeof valor === 'object' && valor !== null && !Array.isArray(valor);
export const comoRegistro = (valor: unknown): Registro => (esRegistro(valor) ? valor : {});
export const comoLista = (valor: unknown): unknown[] =>
  Array.isArray(valor) ? (valor as unknown[]) : [];

const LARGO = 20000;
const AYUDA_DE_DESTINO =
  'Una página, como /precios. Para abrir el formulario escribe #demo. Para otro sitio, la dirección completa con https://.';

function Numero({
  campo,
  valor,
  alCambiar,
}: {
  campo: CampoDelSitio & { tipo: 'numero' | 'soles' };
  valor: unknown;
  alCambiar: (valor: number | null) => void;
}) {
  const decimales = campo.tipo === 'soles' ? 2 : 0;
  const [texto, setTexto] = useState(() =>
    typeof valor === 'number' ? (decimales === 0 ? String(valor) : deEntero(valor, decimales)) : '',
  );
  const invalido = texto.trim() !== '' && aEntero(texto, decimales) === null;
  return (
    <Campo
      campo={
        campo.tipo === 'soles'
          ? { ...basico(campo), tipo: 'decimal', decimales: 2, unidad: 'soles' }
          : { ...basico(campo), tipo: 'entero' }
      }
      sinOpcional
      valor={texto}
      error={invalido ? 'Escribe solo números.' : undefined}
      alCambiar={(nuevo) => {
        const escrito = String(nuevo);
        setTexto(escrito);
        const leido = aEntero(escrito, decimales);
        if (leido !== null || escrito.trim() === '') alCambiar(leido);
      }}
    />
  );
}

const basico = ({ clave, etiqueta, ayuda }: CampoDelSitio) => ({ clave, etiqueta, ayuda });

function sencillo(campo: CampoDelSitio): DefinicionDeCampo {
  const comun = basico(campo);
  switch (campo.tipo) {
    case 'parrafo':
    case 'escrito':
      return { ...comun, tipo: 'parrafo', maximo: LARGO };
    case 'lista':
      return { ...comun, tipo: 'lista', opciones: campo.opciones, obligatorio: true };
    case 'icono':
      return { ...comun, tipo: 'lista', opciones: ICONOS };
    case 'interruptor':
      return { ...comun, tipo: 'interruptor' };
    case 'destino':
      return { ...comun, tipo: 'texto', ayuda: AYUDA_DE_DESTINO };
    default:
      return { ...comun, tipo: 'texto' };
  }
}

function Imagen({
  campo,
  valor,
  alCambiar,
}: {
  campo: CampoDelSitio;
  valor: string;
  alCambiar: (valor: string) => void;
}) {
  const id = useId();
  return (
    <div className="campo">
      <div className="campo-nombre">
        <label htmlFor={id}>{campo.etiqueta}</label>
        {campo.ayuda !== undefined && (
          <Informacion sobre={campo.etiqueta}>{campo.ayuda}</Informacion>
        )}
      </div>
      <SelectorDeImagen
        id={id}
        nombre={campo.etiqueta}
        icono={ImageUp}
        valor={valor}
        conJpg
        alCambiar={alCambiar}
      />
      {valor !== '' && (
        <div>
          <Boton
            icono={Trash2}
            variante="tenue"
            onClick={() => {
              alCambiar('');
            }}
          >
            Quitar imagen
          </Boton>
        </div>
      )}
    </div>
  );
}

function Lineas({
  campo,
  valor,
  alCambiar,
}: {
  campo: CampoDelSitio & { tipo: 'lineas' };
  valor: unknown[];
  alCambiar: (valor: unknown[]) => void;
}) {
  return (
    <div className="campo">
      <div className="campo-nombre">
        <span>{campo.etiqueta}</span>
      </div>
      {valor.map((linea, i) => (
        <div key={i} className="linea-editable">
          <div className="entrada">
            <input
              type="text"
              aria-label={`${campo.etiqueta}, ${String(i + 1)}`}
              value={comoTexto(linea)}
              onChange={(evento) => {
                alCambiar(valor.with(i, evento.target.value));
              }}
            />
          </div>
          <Boton
            icono={Trash2}
            nombre={`Quitar ${campo.uno} ${String(i + 1)}`}
            variante="tenue"
            onClick={() => {
              alCambiar(valor.toSpliced(i, 1));
            }}
          />
        </div>
      ))}
      <div>
        <Boton
          icono={Plus}
          variante="tenue"
          onClick={() => {
            alCambiar([...valor, '']);
          }}
        >
          Agregar {campo.uno}
        </Boton>
      </div>
    </div>
  );
}

export function EditorDeCampos({
  campos,
  valor,
  alCambiar,
}: {
  campos: readonly CampoDelSitio[];
  valor: Registro;
  alCambiar: (valor: Registro) => void;
}) {
  return (
    <div className="campos">
      {campos.map((campo) => {
        const actual = valor[campo.clave];
        const cambiar = (nuevo: unknown) => {
          alCambiar({ ...valor, [campo.clave]: nuevo });
        };
        switch (campo.tipo) {
          case 'grupo':
            return (
              <fieldset key={campo.clave} className="grupo-de-campos">
                <legend>
                  {campo.etiqueta}
                  {campo.ayuda !== undefined && (
                    <Informacion sobre={campo.etiqueta}>{campo.ayuda}</Informacion>
                  )}
                </legend>
                <EditorDeCampos
                  campos={campo.campos}
                  valor={comoRegistro(actual)}
                  alCambiar={cambiar}
                />
              </fieldset>
            );
          case 'elementos':
            return (
              <ListaEditable
                key={campo.clave}
                titulo={campo.etiqueta}
                uno={campo.uno}
                elementos={comoLista(actual)}
                nombreDe={(elemento) => comoTexto(comoRegistro(elemento)[campo.nombraCon])}
                iconoDe={(elemento) => FIGURAS[comoTexto(comoRegistro(elemento)['icono'])]}
                alAgregar={() => elementoNuevo(campo.campos)}
                alCambiar={cambiar}
              >
                {(elemento, alEditar) => (
                  <EditorDeCampos
                    campos={campo.campos}
                    valor={comoRegistro(elemento)}
                    alCambiar={alEditar}
                  />
                )}
              </ListaEditable>
            );
          case 'lineas':
            return (
              <Lineas
                key={campo.clave}
                campo={campo}
                valor={comoLista(actual)}
                alCambiar={cambiar}
              />
            );
          case 'numero':
          case 'soles':
            return <Numero key={campo.clave} campo={campo} valor={actual} alCambiar={cambiar} />;
          case 'imagen':
            return (
              <Imagen
                key={campo.clave}
                campo={campo}
                valor={comoTexto(actual)}
                alCambiar={cambiar}
              />
            );
          default:
            return (
              <div key={campo.clave} className={campo.tipo === 'escrito' ? 'escrito-largo' : ''}>
                <Campo
                  campo={sencillo(campo)}
                  sinOpcional
                  valor={campo.tipo === 'interruptor' ? actual === true : comoTexto(actual)}
                  alCambiar={cambiar}
                />
              </div>
            );
        }
      })}
    </div>
  );
}
