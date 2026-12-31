import { ChefHat, Ellipsis, LogOut, Moon, Server, Sun } from 'lucide-react';
import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Hoja } from '../componentes/Hoja';
import { Segmentos } from '../componentes/Segmentos';
import { Vacio } from '../componentes/Vacio';
import { useMarca, useTema } from '../estado/aplicacion';
import {
  useAhora,
  useFoto,
  useHacer,
  useLugar,
  useNodo,
  usePersona,
  useTienda,
} from '../estado/contexto';
import type { Comanda } from '../nodo/tipos';
import { clases } from '../util/clases';
import { duracion } from '../util/tiempo';
import { AvisosFijos } from './Avisos';
import { AvisosDelNodo } from './AvisosDelNodo';
import { Conexion } from './Conexion';
import { Estado } from './Estado';
import { ProgramaDelLocal } from './ProgramaDelLocal';

const AREA_GUARDADA = 'pos-area';
const SIGUIENTE = {
  recibido: { estado: 'en_preparacion', nombre: 'Preparar' },
  en_preparacion: { estado: 'listo', nombre: 'Listo' },
  listo: { estado: 'entregado', nombre: 'Entregado' },
} as const;
const NOMBRES = { recibido: 'Nuevo', en_preparacion: 'Preparando', listo: 'Listo' } as const;

function Tarjeta({
  comanda,
  area,
  ahora,
}: {
  comanda: Comanda;
  area: { nombre: string; umbralAlertaSeg: number; umbralCriticoSeg: number };
  ahora: number;
}) {
  const { enlace } = useTienda();
  const persona = usePersona();
  const { hacer, ocupado } = useHacer();
  if (comanda.estado === 'entregado') return null;
  const ms = Math.max(0, ahora - Date.parse(comanda.enviadaEn));
  const segundos = ms / 1000;
  const ritmo =
    comanda.estado === 'listo'
      ? 'bien'
      : segundos >= area.umbralCriticoSeg
        ? 'mal'
        : segundos >= area.umbralAlertaSeg
          ? 'atencion'
          : null;
  const siguiente = SIGUIENTE[comanda.estado];
  return (
    <li className={clases('comanda', ritmo && `comanda-${ritmo}`)}>
      <header>
        <h2>{comanda.mesaTexto}</h2>
        <time>{duracion(ms)}</time>
        <small>
          {comanda.mozo}, tanda {comanda.tanda}
        </small>
        <span className="comanda-marca">
          {comanda.esAnulacion
            ? 'Anulación'
            : comanda.esAnadido
              ? `Añadido, ${NOMBRES[comanda.estado].toLowerCase()}`
              : NOMBRES[comanda.estado]}
        </span>
      </header>
      <ul>
        {comanda.items.map(({ id, cantidadMil, texto, modificadores }) => (
          <li key={id}>
            <b>{cantidadMil / 1000}</b>
            <span>
              {texto}
              {modificadores.map((modificador, i) => (
                <small key={`${modificador}-${String(i)}`}>{modificador}</small>
              ))}
            </span>
          </li>
        ))}
      </ul>
      <Boton
        grande
        ancho
        variante={comanda.estado === 'en_preparacion' ? 'principal' : 'secundario'}
        motivo={ocupado ? 'Guardando' : null}
        onClick={() => {
          void hacer(() =>
            enlace.avanzarComanda(
              persona.id,
              comanda.comandaId,
              comanda.esAnulacion ? 'entregado' : siguiente.estado,
            ),
          );
        }}
      >
        {comanda.esAnulacion ? 'Enterado' : siguiente.nombre}
      </Boton>
    </li>
  );
}

export function Cocina({ alSalir }: { alSalir: () => void }) {
  const { carta } = useFoto();
  const { local } = useLugar();
  const persona = usePersona();
  const ahora = useAhora();
  const { comandas } = useNodo();
  const [tema, cambiarTema] = useTema();
  const marca = useMarca();
  const [panel, setPanel] = useState<'menu' | 'nodo' | 'estado' | null>(null);
  const areas = carta.area_preparacion.filter(({ usaPantalla }) => usaPantalla);
  const [areaId, setAreaId] = useState(() => Number(localStorage.getItem(AREA_GUARDADA) ?? 0));
  const elegida = areas.find(({ id }) => id === areaId);
  const visibles = comandas
    .filter(({ areaPreparacionId }) =>
      elegida ? areaPreparacionId === elegida.id : areas.some(({ id }) => id === areaPreparacionId),
    )
    .sort((a, b) => a.enviadaEn.localeCompare(b.enviadaEn));
  const cerrar = () => {
    setPanel(null);
  };
  return (
    <div className="puesto">
      <header className="barra">
        <img
          className="barra-logo"
          src={tema === 'claro' ? marca.logoClaro : marca.logoOscuro}
          alt=""
        />
        <div className="barra-lugar">
          <strong>{elegida?.nombre ?? 'Cocina'}</strong>
          <small>{local.nombre}</small>
        </div>
        {areas.length > 1 && (
          <Segmentos
            nombre="Áreas"
            opciones={[
              { valor: 0, nombre: 'Todas' },
              ...areas.map(({ id, nombre }) => ({ valor: id, nombre })),
            ]}
            valor={elegida?.id ?? 0}
            alElegir={(id) => {
              localStorage.setItem(AREA_GUARDADA, String(id));
              setAreaId(id);
            }}
          />
        )}
        <div className="barra-lado">
          <Conexion
            alAbrir={() => {
              setPanel('estado');
            }}
          />
          <Boton
            icono={Ellipsis}
            nombre="Más opciones"
            variante="tenue"
            onClick={() => {
              setPanel('menu');
            }}
          />
        </div>
      </header>
      <AvisosFijos />
      <AvisosDelNodo
        alConectar={() => {
          setPanel('nodo');
        }}
      />
      <main className="contenido">
        <h1 className="solo-lector">Pedidos por preparar</h1>
        {areas.length === 0 ? (
          <Vacio icono={ChefHat} titulo="Ninguna área usa pantalla">
            Actívala en el panel, en Red, dentro del local.
          </Vacio>
        ) : visibles.length === 0 ? (
          <Vacio icono={ChefHat} titulo="No hay pedidos por preparar" />
        ) : (
          <ul className="comandas">
            {visibles.map((comanda) => {
              const area = areas.find(({ id }) => id === comanda.areaPreparacionId);
              return (
                area && (
                  <Tarjeta key={comanda.comandaId} comanda={comanda} area={area} ahora={ahora} />
                )
              );
            })}
          </ul>
        )}
      </main>
      {panel === 'estado' && <Estado alCerrar={cerrar} />}
      {panel === 'nodo' && <ProgramaDelLocal alCerrar={cerrar} />}
      {panel === 'menu' && (
        <Hoja titulo={persona.nombre} alCerrar={cerrar}>
          <div className="menu">
            <Boton
              icono={Server}
              onClick={() => {
                setPanel('nodo');
              }}
            >
              Programa del local
            </Boton>
            <Boton icono={tema === 'claro' ? Moon : Sun} onClick={cambiarTema}>
              {tema === 'claro' ? 'Tema oscuro' : 'Tema claro'}
            </Boton>
            <Boton icono={LogOut} onClick={alSalir}>
              Cambiar de persona
            </Boton>
          </div>
        </Hoja>
      )}
    </div>
  );
}
