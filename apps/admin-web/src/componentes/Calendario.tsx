import { CalendarDays, ChevronLeft, ChevronRight } from 'lucide-react';
import { useRef, useState, type KeyboardEvent } from 'react';
import { clases } from '../util/clases';
import {
  diasDelMes,
  hoyEnLima,
  nombreDelMes,
  sumarDias,
  sumarMeses,
  type Rango,
} from '../util/fechas';
import { fechaCorta } from '../util/formato';
import { Boton } from './Boton';
import { Flotante } from './Flotante';

const DIAS = ['Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá', 'Do'];
const PASOS: Record<string, number> = {
  ArrowLeft: -1,
  ArrowRight: 1,
  ArrowUp: -7,
  ArrowDown: 7,
};

interface PropiedadesDelMes {
  inicial: string;
  desde?: string | null;
  hasta?: string | null;
  maximo?: string;
  alElegir: (dia: string) => void;
}

export function Mes({ inicial, desde, hasta, maximo, alElegir }: PropiedadesDelMes) {
  const [activo, setActivo] = useState(inicial);
  const cuadro = useRef<HTMLDivElement>(null);
  const mes = activo.slice(0, 7);
  const hoy = hoyEnLima();
  const permitido = (dia: string) => maximo === undefined || dia <= maximo;

  const irA = (dia: string) => {
    if (!permitido(dia)) return;
    setActivo(dia);
    requestAnimationFrame(() => {
      cuadro.current?.querySelector<HTMLButtonElement>(`[data-dia="${dia}"]`)?.focus();
    });
  };
  const alTeclear = (evento: KeyboardEvent) => {
    const paso = PASOS[evento.key];
    if (paso === undefined) return;
    evento.preventDefault();
    irA(sumarDias(activo, paso));
  };

  return (
    <div className="calendario">
      <div className="calendario-cabeza">
        <Boton
          icono={ChevronLeft}
          nombre="Mes anterior"
          variante="tenue"
          onClick={() => {
            setActivo(`${sumarMeses(mes, -1)}-01`);
          }}
        />
        <strong aria-live="polite">{nombreDelMes(mes)}</strong>
        <Boton
          icono={ChevronRight}
          nombre="Mes siguiente"
          variante="tenue"
          motivo={permitido(`${sumarMeses(mes, 1)}-01`) ? null : 'Todavía no llega ese mes'}
          onClick={() => {
            setActivo(`${sumarMeses(mes, 1)}-01`);
          }}
        />
      </div>
      <div className="calendario-dias" aria-hidden>
        {DIAS.map((dia) => (
          <span key={dia}>{dia}</span>
        ))}
      </div>
      <div
        ref={cuadro}
        className="calendario-dias"
        role="group"
        aria-label={nombreDelMes(mes)}
        onKeyDown={alTeclear}
      >
        {diasDelMes(mes).map((dia) => {
          const extremo = dia === desde || dia === hasta;
          const dentro = Boolean(desde && hasta && dia > desde && dia < hasta);
          return (
            <button
              key={dia}
              type="button"
              data-dia={dia}
              data-foco={dia === activo || undefined}
              disabled={!permitido(dia)}
              tabIndex={dia === activo ? 0 : -1}
              aria-label={fechaCorta(dia)}
              aria-pressed={extremo}
              aria-current={dia === hoy ? 'date' : undefined}
              className={clases(
                'dia',
                extremo && 'elegido',
                dentro && 'dentro',
                !dia.startsWith(mes) && 'ajeno',
              )}
              onClick={() => {
                setActivo(dia);
                alElegir(dia);
              }}
            >
              {Number(dia.slice(8))}
            </button>
          );
        })}
      </div>
    </div>
  );
}

export function CampoDeFecha({
  nombre,
  id,
  valor,
  alElegir,
  invalido,
}: {
  nombre: string;
  id?: string;
  valor: string | null;
  alElegir: (dia: string) => void;
  invalido?: boolean;
}) {
  const ancla = useRef<HTMLButtonElement>(null);
  const [abierto, setAbierto] = useState(false);
  return (
    <>
      <button
        ref={ancla}
        id={id}
        type="button"
        className="lista-boton"
        aria-label={`${nombre}: ${valor === null ? 'sin fecha' : fechaCorta(valor)}`}
        aria-haspopup="dialog"
        aria-expanded={abierto}
        aria-invalid={invalido || undefined}
        onClick={() => {
          setAbierto(!abierto);
        }}
      >
        <span className={clases('lista-valor', valor === null && 'tenue')}>
          {valor === null ? 'Elige una fecha' : fechaCorta(valor)}
        </span>
        <CalendarDays size={16} aria-hidden />
      </button>
      {abierto && (
        <Flotante
          ancla={ancla}
          alCerrar={() => {
            setAbierto(false);
          }}
        >
          <Mes
            inicial={valor ?? hoyEnLima()}
            desde={valor}
            alElegir={(dia) => {
              alElegir(dia);
              setAbierto(false);
              ancla.current?.focus();
            }}
          />
        </Flotante>
      )}
    </>
  );
}

export function ElegirRango({
  valor,
  alElegir,
}: {
  valor: Rango;
  alElegir: (rango: Rango) => void;
}) {
  const [inicio, setInicio] = useState<string | null>(null);
  return (
    <div>
      <Mes
        inicial={valor.hasta}
        desde={inicio ?? valor.desde}
        hasta={inicio === null ? valor.hasta : null}
        maximo={hoyEnLima()}
        alElegir={(dia) => {
          if (inicio === null) setInicio(dia);
          else
            alElegir(dia < inicio ? { desde: dia, hasta: inicio } : { desde: inicio, hasta: dia });
        }}
      />
      <p className="calendario-guia">
        {inicio === null ? 'Elige el primer día' : 'Ahora elige el último día'}
      </p>
    </div>
  );
}
