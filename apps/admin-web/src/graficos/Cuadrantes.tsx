import { useState, type CSSProperties } from 'react';
import { clases } from '../util/clases';
import { numero, soles } from '../util/formato';

export type Cuadrante = 'estrella' | 'caballo_de_batalla' | 'rompecabezas' | 'perro';

export interface Plato {
  producto_id: number;
  nombre: string;
  unidades_mil: number;
  contribucion_unit_cent: number | null;
  contribucion_total_cent: number | null;
  cuadrante: Cuadrante | null;
}

export interface PlatoClasificado extends Plato {
  contribucion_unit_cent: number;
  contribucion_total_cent: number;
  cuadrante: Cuadrante;
}

export interface Ingenieria {
  categorias: { id: number; nombre: string }[];
  umbral_unidades_mil: number | null;
  umbral_contribucion_cent: number | null;
  platos: Plato[];
}

export interface Mapa {
  umbral_unidades_mil: number;
  umbral_contribucion_cent: number;
  platos: PlatoClasificado[];
}

const estaClasificado = (plato: Plato): plato is PlatoClasificado =>
  plato.cuadrante !== null && plato.contribucion_unit_cent !== null;

export function mapaDe({
  platos,
  umbral_unidades_mil,
  umbral_contribucion_cent,
}: Ingenieria): Mapa | null {
  const clasificados = platos.filter(estaClasificado);
  if (
    umbral_unidades_mil === null ||
    umbral_contribucion_cent === null ||
    clasificados.length === 0
  ) {
    return null;
  }
  return { umbral_unidades_mil, umbral_contribucion_cent, platos: clasificados };
}

export const CUADRANTES: Record<Cuadrante, { nombre: string; que: string; consejo: string }> = {
  estrella: {
    nombre: 'Estrella',
    que: 'Se vende mucho y deja mucho',
    consejo: 'Protégelo: que nunca falte y que nunca baje de calidad.',
  },
  caballo_de_batalla: {
    nombre: 'Caballo de batalla',
    que: 'Se vende mucho y deja poco',
    consejo: 'Trabaja el costo o sube el precio con cuidado. No lo saques: vienen por él.',
  },
  rompecabezas: {
    nombre: 'Rompecabezas',
    que: 'Se vende poco y deja mucho',
    consejo: 'Dale mejor ubicación en la carta o pide que lo ofrezcan en la mesa.',
  },
  perro: {
    nombre: 'Perro',
    que: 'Se vende poco y deja poco',
    consejo: 'Ocupa espacio, insumos y atención. Es candidato a salir de la carta.',
  },
};

const ANCHO = 680;
const ALTO = 400;
const MARGEN = { izquierda: 66, derecha: 18, arriba: 18, abajo: 46 };
const RADIO = 7;
const MARCAS: Record<Cuadrante, string> = {
  estrella: 'M0-9 2.6-3 9-2.6 4.2 1.8 5.6 8 0 4.6-5.6 8-4.2 1.8-9-2.6-2.6-3Z',
  caballo_de_batalla: 'M-6.5-6.5H6.5V6.5H-6.5Z',
  rompecabezas: 'M0-8.5 8.5 0 0 8.5-8.5 0Z',
  perro: 'M0-7A7 7 0 1 1 0 7 7 7 0 1 1 0-7Z',
};

export function MarcaDeCuadrante({ cuadrante }: { cuadrante: Cuadrante }) {
  return (
    <svg
      className={`marca-${cuadrante}`}
      viewBox="-10 -10 20 20"
      width="14"
      height="14"
      aria-hidden
    >
      <path d={MARCAS[cuadrante]} />
    </svg>
  );
}

export function GraficoDeCuadrantes({
  datos,
  elegido,
  alElegir,
}: {
  datos: Mapa;
  elegido: number | null;
  alElegir: (plato: PlatoClasificado | null) => void;
}) {
  const [apuntado, setApuntado] = useState<number | null>(null);
  const { platos } = datos;
  const contribuciones = platos.map((plato) => plato.contribucion_unit_cent);
  const mayorX =
    Math.max(datos.umbral_unidades_mil, ...platos.map((p) => p.unidades_mil), 1) * 1.06;
  const mayorY = Math.max(datos.umbral_contribucion_cent, ...contribuciones, 1) * 1.08;
  const menorY = Math.min(0, ...contribuciones);
  const x = (valor: number) =>
    MARGEN.izquierda + (valor / mayorX) * (ANCHO - MARGEN.izquierda - MARGEN.derecha);
  const y = (valor: number) =>
    ALTO -
    MARGEN.abajo -
    ((valor - menorY) / (mayorY - menorY)) * (ALTO - MARGEN.arriba - MARGEN.abajo);
  const [cortaX, cortaY] = [x(datos.umbral_unidades_mil), y(datos.umbral_contribucion_cent)];
  const [fin, base] = [ANCHO - MARGEN.derecha, ALTO - MARGEN.abajo];
  const destacado = platos.find((p) => p.producto_id === (apuntado ?? elegido));

  return (
    <div className="cuadrantes">
      <svg
        viewBox={`0 0 ${String(ANCHO)} ${String(ALTO)}`}
        role="group"
        aria-label="Platos por unidades vendidas y contribución por unidad"
      >
        <g className="zonas">
          <rect
            className="marca-rompecabezas"
            x={MARGEN.izquierda}
            y={MARGEN.arriba}
            width={cortaX - MARGEN.izquierda}
            height={cortaY - MARGEN.arriba}
          />
          <rect
            className="marca-estrella"
            x={cortaX}
            y={MARGEN.arriba}
            width={fin - cortaX}
            height={cortaY - MARGEN.arriba}
          />
          <rect
            className="marca-perro"
            x={MARGEN.izquierda}
            y={cortaY}
            width={cortaX - MARGEN.izquierda}
            height={base - cortaY}
          />
          <rect
            className="marca-caballo_de_batalla"
            x={cortaX}
            y={cortaY}
            width={fin - cortaX}
            height={base - cortaY}
          />
        </g>
        <g className="ejes">
          <line x1={MARGEN.izquierda} x2={fin} y1={base} y2={base} />
          <line x1={MARGEN.izquierda} x2={MARGEN.izquierda} y1={MARGEN.arriba} y2={base} />
          <line className="corte" x1={MARGEN.izquierda} x2={fin} y1={cortaY} y2={cortaY} />
          <line className="corte" x1={cortaX} x2={cortaX} y1={MARGEN.arriba} y2={base} />
          <text x={MARGEN.izquierda - 8} y={cortaY + 4} textAnchor="end">
            {soles(datos.umbral_contribucion_cent)}
          </text>
          <text x={cortaX} y={base + 17} textAnchor="middle">
            {`${numero(datos.umbral_unidades_mil)} u.`}
          </text>
          <text x={(MARGEN.izquierda + fin) / 2} y={ALTO - 7} textAnchor="middle">
            Unidades vendidas
          </text>
        </g>
        {destacado && (
          <g className="mira">
            <line
              x1={x(destacado.unidades_mil)}
              x2={x(destacado.unidades_mil)}
              y1={y(destacado.contribucion_unit_cent)}
              y2={base}
            />
            <line
              x1={MARGEN.izquierda}
              x2={x(destacado.unidades_mil)}
              y1={y(destacado.contribucion_unit_cent)}
              y2={y(destacado.contribucion_unit_cent)}
            />
          </g>
        )}
        {platos.map((plato, i) => {
          const activo = plato.producto_id === elegido;
          return (
            <g
              key={plato.producto_id}
              role="button"
              tabIndex={0}
              aria-pressed={activo}
              aria-label={`${plato.nombre}, ${CUADRANTES[plato.cuadrante].nombre}: ${numero(plato.unidades_mil)} unidades, ${soles(plato.contribucion_unit_cent)} por unidad`}
              className={clases('punto', `marca-${plato.cuadrante}`, activo && 'activo')}
              transform={`translate(${x(plato.unidades_mil).toFixed(1)} ${y(plato.contribucion_unit_cent).toFixed(1)})`}
              onMouseEnter={() => {
                setApuntado(plato.producto_id);
              }}
              onMouseLeave={() => {
                setApuntado(null);
              }}
              onFocus={() => {
                setApuntado(plato.producto_id);
              }}
              onBlur={() => {
                setApuntado(null);
              }}
              onClick={() => {
                alElegir(activo ? null : plato);
              }}
              onKeyDown={(evento) => {
                if (evento.key !== 'Enter' && evento.key !== ' ') return;
                evento.preventDefault();
                alElegir(activo ? null : plato);
              }}
            >
              <circle className="zona" r={RADIO * 2.2} />
              <g className="punto-marca" style={{ '--turno': String(i) } as CSSProperties}>
                <path d={MARCAS[plato.cuadrante]} />
              </g>
            </g>
          );
        })}
        {destacado && (
          <text
            className="punto-nombre"
            x={x(destacado.unidades_mil) + (x(destacado.unidades_mil) > ANCHO * 0.6 ? -15 : 15)}
            y={y(destacado.contribucion_unit_cent) + 4}
            textAnchor={x(destacado.unidades_mil) > ANCHO * 0.6 ? 'end' : 'start'}
          >
            {`${destacado.nombre}, ${soles(destacado.contribucion_unit_cent)} por unidad`}
          </text>
        )}
      </svg>
    </div>
  );
}
