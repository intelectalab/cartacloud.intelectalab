import { Bell, CalendarRange, CircleHelp, Menu as IconoMenu, Moon, Sun } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useConsulta } from '../api/contexto';
import { Boton } from '../componentes/Boton';
import { ElegirRango } from '../componentes/Calendario';
import { PanelLateral } from '../componentes/Dialogo';
import { Flotante } from '../componentes/Flotante';
import { ListaDesplegable } from '../componentes/ListaDesplegable';
import { useMarca } from '../marca/contexto';
import { fechaCorta } from '../util/formato';
import { AvisosVigentes, type RespuestaDeAvisos } from './AvisosVigentes';
import { useFiltros } from './filtros';
import type { Pantalla } from './pantallas';
import { useSesion } from './sesion';

const RED = 'red';
const CADA_CINCO_MINUTOS = 300_000;
const PERIODOS = [
  { id: 'hoy', nombre: 'Hoy' },
  { id: '7d', nombre: '7 días' },
  { id: 'mes', nombre: 'Mes' },
];

function SelectorDeLocal() {
  const sesion = useSesion();
  const { local, elegirLocal } = useFiltros();
  const opciones = [
    ...(sesion.todaLaEmpresa ? [{ valor: RED, nombre: 'Toda la red' }] : []),
    ...sesion.locales.map(({ id, nombre }) => ({ valor: id, nombre })),
  ];
  return (
    <ListaDesplegable
      nombre="Local"
      compacta
      valor={local ?? RED}
      opciones={opciones}
      alElegir={(valor) => {
        elegirLocal(valor === RED ? null : valor);
      }}
    />
  );
}

function SelectorDePeriodo() {
  const { periodo, desde, hasta, elegirPeriodo } = useFiltros();
  const ancla = useRef<HTMLDivElement>(null);
  const [abierto, setAbierto] = useState(false);
  const otro = periodo.includes('_');
  return (
    <div className="periodo" role="group" aria-label="Periodo" ref={ancla}>
      {PERIODOS.map(({ id, nombre }) => (
        <button
          key={id}
          type="button"
          aria-pressed={periodo === id}
          onClick={() => {
            elegirPeriodo(id);
          }}
        >
          {nombre}
        </button>
      ))}
      <button
        type="button"
        aria-label={otro ? undefined : 'Otras fechas'}
        aria-pressed={otro}
        aria-expanded={abierto}
        onClick={() => {
          setAbierto(!abierto);
        }}
      >
        <CalendarRange size={15} aria-hidden />
        <span className={otro ? undefined : 'texto-ancho'}>
          {otro
            ? `${fechaCorta(desde).slice(0, 5)} al ${fechaCorta(hasta).slice(0, 5)}`
            : 'Otras fechas'}
        </span>
      </button>
      {abierto && (
        <Flotante
          ancla={ancla}
          alCerrar={() => {
            setAbierto(false);
          }}
        >
          <ElegirRango
            valor={{ desde, hasta }}
            alElegir={(rango) => {
              elegirPeriodo(`${rango.desde}_${rango.hasta}`);
              setAbierto(false);
            }}
          />
        </Flotante>
      )}
    </div>
  );
}

export function Barra({
  pantalla,
  alAbrirMenu,
  alAbrirAyuda,
}: {
  pantalla: Pantalla | undefined;
  alAbrirMenu: () => void;
  alAbrirAyuda: (() => void) | null;
}) {
  const { tema, cambiarTema } = useMarca();
  const [avisos, setAvisos] = useState(false);
  const vigentes = useConsulta<RespuestaDeAvisos>('avisos');
  const cuantos = vigentes.tipo === 'lista' ? vigentes.datos.datos.length : 0;
  const actualizar =
    vigentes.tipo === 'lista'
      ? vigentes.recargar
      : vigentes.tipo === 'error'
        ? vigentes.reintentar
        : undefined;
  useEffect(() => {
    if (actualizar === undefined) return;
    const reloj = setInterval(() => {
      if (!document.hidden) actualizar();
    }, CADA_CINCO_MINUTOS);
    return () => {
      clearInterval(reloj);
    };
  }, [actualizar]);
  const filtros = pantalla?.filtros ?? 'ninguno';
  return (
    <header className="barra">
      <span className="solo-celular">
        <Boton icono={IconoMenu} nombre="Abrir el menú" variante="tenue" onClick={alAbrirMenu} />
      </span>
      <h1>{pantalla?.nombre ?? 'Página no encontrada'}</h1>
      {filtros !== 'ninguno' && (
        <div className="barra-filtros">
          <SelectorDeLocal />
          {filtros === 'local_y_periodo' && <SelectorDePeriodo />}
        </div>
      )}
      <div className="barra-acciones">
        <Boton
          icono={tema === 'claro' ? Moon : Sun}
          nombre={tema === 'claro' ? 'Usar tema oscuro' : 'Usar tema claro'}
          variante="tenue"
          onClick={cambiarTema}
        />
        <span className="campana">
          <Boton
            icono={Bell}
            nombre={cuantos === 0 ? 'Avisos' : `Avisos: ${String(cuantos)}`}
            variante="tenue"
            onClick={() => {
              actualizar?.();
              setAvisos(true);
            }}
          />
          {cuantos > 0 && (
            <span className="campana-numero" aria-hidden>
              {cuantos}
            </span>
          )}
        </span>
        {alAbrirAyuda && (
          <Boton
            icono={CircleHelp}
            nombre="Ayuda de esta pantalla"
            variante="tenue"
            onClick={alAbrirAyuda}
          />
        )}
      </div>
      {avisos && (
        <PanelLateral
          titulo="Avisos"
          alCerrar={() => {
            setAvisos(false);
          }}
        >
          <AvisosVigentes
            consulta={vigentes}
            alAbrir={() => {
              setAvisos(false);
            }}
          />
        </PanelLateral>
      )}
    </header>
  );
}
