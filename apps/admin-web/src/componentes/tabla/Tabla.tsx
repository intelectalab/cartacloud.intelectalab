import {
  Archive,
  ArrowDownUp,
  ChevronLeft,
  ChevronRight,
  Eye,
  ListFilter,
  MoveDown,
  MoveUp,
  Pencil,
  RotateCcw,
  Search,
  UserX,
  type LucideIcon,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Link, useNavigate } from 'react-router';
import { useConFiltros } from '../../estructura/filtros';
import { clases } from '../../util/clases';
import { Boton } from '../Boton';
import { Descargar, type Descarga } from '../Descargar';
import { ListaDesplegable, type Opcion } from '../ListaDesplegable';
import type { Valor } from './filas';
import { FILAS_POR_PAGINA, type FilasPorPagina } from './paginas';

export interface Columna<T> {
  id: string;
  titulo: string;
  valor: (fila: T) => Valor;
  celda?: (fila: T) => ReactNode;
  numerica?: boolean;
  insignia?: (fila: T) => string | null;
}

export interface Filtro {
  id: string;
  nombre: string;
  opciones: readonly Opcion[];
}

export interface OrdenElegido {
  columna: string;
  ascendente: boolean;
}

export interface Accion {
  tipo: 'editar' | 'archivar' | 'desactivar' | 'reactivar';
  nombre?: string;
  motivo?: string | null;
  alUsar: () => void;
}

export interface Comunes<T> {
  nombre: string;
  columnas: readonly Columna<T>[];
  claveDe: (fila: T) => string;
  destinoDe?: (fila: T) => string;
  sinDetalle?: string;
  accionesDe?: (fila: T) => readonly Accion[];
  accionPrincipal?: ReactNode;
}

interface Propiedades<T> extends Comunes<T> {
  descarga?: Descarga | undefined;
  filas: readonly T[];
  estado?: ReactNode;
  busqueda: { valor: string; alCambiar: (texto: string) => void; motivo?: string | null };
  filtros: {
    lista: readonly Filtro[];
    valores: Readonly<Record<string, string>>;
    alCambiar: (id: string, valor: string | null) => void;
  };
  orden: {
    valor: OrdenElegido | null;
    alCambiar: (orden: OrdenElegido | null) => void;
    motivo?: string | null;
  };
  paginas: {
    texto: string;
    porPagina: FilasPorPagina;
    alCambiarFilas: (filas: FilasPorPagina) => void;
    anterior: (() => void) | null;
    siguiente: (() => void) | null;
  };
}

const TODOS = '';
const ICONOS: Record<Accion['tipo'], { icono: LucideIcon; nombre: string }> = {
  editar: { icono: Pencil, nombre: 'Editar' },
  archivar: { icono: Archive, nombre: 'Archivar' },
  desactivar: { icono: UserX, nombre: 'Desactivar' },
  reactivar: { icono: RotateCcw, nombre: 'Reactivar' },
};

export function Tabla<T>(propiedades: Propiedades<T>) {
  const { nombre, columnas, filas, claveDe, destinoDe, sinDetalle, accionesDe, estado } =
    propiedades;
  const { busqueda, filtros, orden, paginas, accionPrincipal, descarga } = propiedades;
  const [barra, setBarra] = useState<'filtro' | 'orden' | null>(null);
  const navegar = useNavigate();
  const conFiltros = useConFiltros();
  const activos = filtros.lista.filter(({ id }) => filtros.valores[id] !== undefined).length;
  const alternar = (cual: 'filtro' | 'orden') => () => {
    setBarra(barra === cual ? null : cual);
  };
  const conAcciones = destinoDe !== undefined || sinDetalle !== undefined || accionesDe;

  return (
    <div className="tabla-caja">
      <div className="tabla-barra">
        <label className={clases('buscador', busqueda.motivo && 'apagado')}>
          <Search size={16} aria-hidden />
          <input
            type="text"
            placeholder={busqueda.motivo ?? 'Buscar'}
            aria-label={`Buscar en ${nombre}`}
            disabled={typeof busqueda.motivo === 'string'}
            value={busqueda.valor}
            onChange={(evento) => {
              busqueda.alCambiar(evento.target.value);
            }}
          />
        </label>
        <div className="tabla-botones">
          <Boton
            icono={ListFilter}
            abierto={barra === 'filtro'}
            motivo={filtros.lista.length === 0 ? 'Esta lista no tiene filtros' : null}
            onClick={alternar('filtro')}
          >
            Filtro
            {activos > 0 && <span className="cuenta">{activos}</span>}
          </Boton>
          <Boton
            icono={ArrowDownUp}
            abierto={barra === 'orden'}
            motivo={orden.motivo ?? null}
            onClick={alternar('orden')}
          >
            Ordenar
          </Boton>
          {descarga && <Descargar {...descarga} />}
          {accionPrincipal}
        </div>
      </div>
      {barra === 'filtro' && (
        <div className="tabla-desplegada">
          {filtros.lista.map(({ id, nombre: etiqueta, opciones }) => (
            <div key={id} className="campo">
              <span className="campo-nombre">{etiqueta}</span>
              <ListaDesplegable
                nombre={etiqueta}
                valor={filtros.valores[id] ?? TODOS}
                opciones={[{ valor: TODOS, nombre: 'Todos' }, ...opciones]}
                alElegir={(valor) => {
                  filtros.alCambiar(id, valor === TODOS ? null : valor);
                }}
              />
            </div>
          ))}
        </div>
      )}
      {barra === 'orden' && (
        <div className="tabla-desplegada">
          <div className="campo">
            <span className="campo-nombre">Ordenar por</span>
            <ListaDesplegable
              nombre="Ordenar por"
              sinElegir="Orden inicial"
              valor={orden.valor?.columna ?? null}
              opciones={columnas.map(({ id, titulo }) => ({ valor: id, nombre: titulo }))}
              alElegir={(columna) => {
                orden.alCambiar({ columna, ascendente: orden.valor?.ascendente ?? true });
              }}
            />
          </div>
          <div className="segmentos" role="group" aria-label="Sentido del orden">
            {[true, false].map((ascendente) => (
              <button
                key={String(ascendente)}
                type="button"
                aria-pressed={orden.valor?.ascendente === ascendente}
                disabled={orden.valor === null}
                onClick={() => {
                  if (orden.valor) orden.alCambiar({ ...orden.valor, ascendente });
                }}
              >
                {ascendente ? <MoveUp size={15} aria-hidden /> : <MoveDown size={15} aria-hidden />}
                {ascendente ? 'De menor a mayor' : 'De mayor a menor'}
              </button>
            ))}
          </div>
        </div>
      )}
      <div className="tabla-marco">
        <table>
          <caption className="solo-lector">{nombre}</caption>
          <thead>
            <tr>
              {columnas.map(({ id, titulo, numerica }) => (
                <th
                  key={id}
                  scope="col"
                  className={clases(numerica && 'numero')}
                  aria-sort={
                    orden.valor?.columna === id
                      ? orden.valor.ascendente
                        ? 'ascending'
                        : 'descending'
                      : undefined
                  }
                >
                  {titulo}
                </th>
              ))}
              {conAcciones && (
                <th scope="col" className="numero">
                  Acciones
                </th>
              )}
            </tr>
          </thead>
          <tbody>
            {estado === undefined &&
              filas.map((fila) => {
                const destino = destinoDe && conFiltros(destinoDe(fila));
                return (
                  <tr
                    key={claveDe(fila)}
                    className={clases(destino !== undefined && 'con-detalle')}
                    onClick={(evento) => {
                      const tocado = evento.target as Element;
                      if (destino === undefined || tocado.closest('a, button, .flotante, dialog')) {
                        return;
                      }
                      if (window.getSelection()?.toString()) return;
                      void navegar(destino);
                    }}
                  >
                    {columnas.map(({ id, titulo, celda, valor, numerica, insignia }, i) => {
                      const marca = insignia?.(fila) ?? null;
                      const contenido = celda ? celda(fila) : (valor(fila) ?? 'Sin dato');
                      return (
                        <td key={id} data-titulo={titulo} className={clases(numerica && 'numero')}>
                          {i === 0 && destino !== undefined ? (
                            <Link to={destino} className="fila-nombre">
                              {contenido}
                            </Link>
                          ) : (
                            contenido
                          )}
                          {marca !== null && <span className="insignia">{marca}</span>}
                        </td>
                      );
                    })}
                    {conAcciones && (
                      <td className="numero celda-acciones">
                        {destino !== undefined ? (
                          <Link to={destino} className="boton boton-tenue boton-icono">
                            <Eye size={17} aria-hidden />
                            <span className="solo-lector">Ver detalle</span>
                          </Link>
                        ) : (
                          <Boton
                            icono={Eye}
                            nombre="Ver detalle"
                            variante="tenue"
                            motivo={sinDetalle ?? null}
                          />
                        )}
                        {accionesDe?.(fila).map(({ tipo, nombre: propio, motivo, alUsar }) => (
                          <Boton
                            key={tipo}
                            {...ICONOS[tipo]}
                            {...(propio === undefined ? {} : { nombre: propio })}
                            variante="tenue"
                            motivo={motivo ?? null}
                            onClick={alUsar}
                          />
                        ))}
                      </td>
                    )}
                  </tr>
                );
              })}
          </tbody>
        </table>
        {estado}
      </div>
      <div className="tabla-pie">
        <div className="tabla-filas">
          <span>Filas</span>
          <ListaDesplegable
            nombre="Filas"
            compacta
            valor={String(paginas.porPagina)}
            opciones={FILAS_POR_PAGINA.map((n) => ({ valor: String(n), nombre: String(n) }))}
            alElegir={(valor) => {
              const filas = FILAS_POR_PAGINA.find((n) => String(n) === valor);
              if (filas !== undefined) paginas.alCambiarFilas(filas);
            }}
          />
        </div>
        <span aria-live="polite">{paginas.texto}</span>
        <div className="tabla-pasos">
          <Boton
            icono={ChevronLeft}
            nombre="Página anterior"
            motivo={paginas.anterior ? null : 'No hay página anterior'}
            onClick={() => paginas.anterior?.()}
          />
          <Boton
            icono={ChevronRight}
            nombre="Página siguiente"
            motivo={paginas.siguiente ? null : 'No hay más páginas'}
            onClick={() => paginas.siguiente?.()}
          />
        </div>
      </div>
    </div>
  );
}
