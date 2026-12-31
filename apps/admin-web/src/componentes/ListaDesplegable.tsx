import { Check, ChevronDown, Plus, Search } from 'lucide-react';
import { useId, useRef, useState, type KeyboardEvent } from 'react';
import { clases } from '../util/clases';
import { contiene } from '../util/texto';
import { Flotante } from './Flotante';

export interface Opcion {
  valor: string;
  nombre: string;
  detalle?: string;
}

interface Propiedades {
  nombre: string;
  id?: string;
  valor: string | null;
  opciones: readonly Opcion[];
  alElegir: (valor: string) => void;
  sinElegir?: string;
  sinOpciones?: string;
  crear?: { texto: string; alCrear: () => void };
  compacta?: boolean;
  invalida?: boolean;
}

const MINIMO_PARA_BUSCAR = 8;

export const conNinguno = (opciones: readonly Opcion[], agregar: boolean): readonly Opcion[] =>
  agregar ? [{ valor: '', nombre: 'Ninguno' }, ...opciones] : opciones;

export function ListaDesplegable({
  nombre,
  id,
  valor,
  opciones,
  alElegir,
  sinElegir = 'Elige una opción',
  sinOpciones = 'No hay opciones',
  crear,
  compacta,
  invalida,
}: Propiedades) {
  const ancla = useRef<HTMLButtonElement>(null);
  const lista = useId();
  const [abierta, setAbierta] = useState(false);
  const [busqueda, setBusqueda] = useState('');
  const [activa, setActiva] = useState(0);
  const visibles = opciones.filter((opcion) => contiene(opcion.nombre, busqueda));
  const elegida = opciones.find((opcion) => opcion.valor === valor);

  const abrir = () => {
    setBusqueda('');
    setActiva(
      Math.max(
        0,
        opciones.findIndex((opcion) => opcion.valor === valor),
      ),
    );
    setAbierta(true);
  };
  const cerrar = () => {
    setAbierta(false);
    ancla.current?.focus();
  };
  const elegir = (opcion: Opcion | undefined) => {
    if (opcion === undefined) return;
    alElegir(opcion.valor);
    cerrar();
  };
  const alTeclear = (evento: KeyboardEvent) => {
    const saltos: Record<string, number> = {
      ArrowDown: Math.min(activa + 1, visibles.length - 1),
      ArrowUp: Math.max(activa - 1, 0),
      Home: 0,
      End: visibles.length - 1,
    };
    const destino = saltos[evento.key];
    if (destino !== undefined) {
      evento.preventDefault();
      setActiva(destino);
      document.getElementById(`${lista}-${String(destino)}`)?.scrollIntoView({ block: 'nearest' });
    } else if (evento.key === 'Enter') {
      evento.preventDefault();
      elegir(visibles[activa]);
    } else if (evento.key === 'Tab') setAbierta(false);
  };

  const conBuscador = opciones.length >= MINIMO_PARA_BUSCAR;
  const atributos = {
    role: 'combobox',
    'aria-expanded': true,
    'aria-controls': lista,
    'aria-activedescendant': visibles.length > 0 ? `${lista}-${String(activa)}` : undefined,
    onKeyDown: alTeclear,
  };

  return (
    <>
      <button
        ref={ancla}
        id={id}
        type="button"
        className={clases('lista-boton', compacta && 'lista-compacta')}
        aria-label={`${nombre}: ${elegida?.nombre ?? sinElegir}`}
        aria-haspopup="listbox"
        aria-expanded={abierta}
        aria-invalid={invalida || undefined}
        onClick={() => {
          if (abierta) setAbierta(false);
          else abrir();
        }}
        onKeyDown={(evento) => {
          if (abierta || !['ArrowDown', 'ArrowUp'].includes(evento.key)) return;
          evento.preventDefault();
          abrir();
        }}
      >
        <span className={clases('lista-valor', !elegida && 'tenue')}>
          {elegida?.nombre ?? sinElegir}
        </span>
        <ChevronDown size={16} aria-hidden />
      </button>
      {abierta && (
        <Flotante
          ancla={ancla}
          mismoAncho
          alCerrar={() => {
            setAbierta(false);
          }}
        >
          <div className="lista-panel">
            {conBuscador && (
              <label className="lista-buscador">
                <Search size={15} aria-hidden />
                <input
                  data-foco
                  {...atributos}
                  aria-label={`Buscar en ${nombre}`}
                  placeholder="Buscar"
                  value={busqueda}
                  onChange={(evento) => {
                    setBusqueda(evento.target.value);
                    setActiva(0);
                  }}
                />
              </label>
            )}
            <div
              id={lista}
              role="listbox"
              aria-label={nombre}
              className="lista-opciones"
              {...(conBuscador
                ? {}
                : {
                    tabIndex: 0,
                    'data-foco': true,
                    'aria-activedescendant': atributos['aria-activedescendant'],
                    onKeyDown: alTeclear,
                  })}
            >
              {visibles.map((opcion, i) => (
                <div
                  key={opcion.valor}
                  id={`${lista}-${String(i)}`}
                  role="option"
                  aria-selected={opcion.valor === valor}
                  className={clases('lista-opcion', i === activa && 'activa')}
                  onPointerMove={() => {
                    setActiva(i);
                  }}
                  onClick={() => {
                    elegir(opcion);
                  }}
                >
                  <span>
                    {opcion.nombre}
                    {opcion.detalle !== undefined && <small>{opcion.detalle}</small>}
                  </span>
                  {opcion.valor === valor && <Check size={16} aria-hidden />}
                </div>
              ))}
            </div>
            {visibles.length === 0 && (
              <p className="lista-vacia">
                {opciones.length === 0 ? sinOpciones : 'Ninguna opción coincide'}
              </p>
            )}
            {crear && (
              <button
                type="button"
                className="lista-crear"
                onClick={() => {
                  setAbierta(false);
                  crear.alCrear();
                }}
              >
                <Plus size={16} aria-hidden />
                {crear.texto}
              </button>
            )}
          </div>
        </Flotante>
      )}
    </>
  );
}
