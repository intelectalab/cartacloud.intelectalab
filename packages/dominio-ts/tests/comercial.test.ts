import { readFileSync } from 'node:fs';
import { expect, it } from 'vitest';
import {
  aplicarPromociones,
  calcularCombo,
  CalculoInvalido,
  canjearPuntos,
  cantidadDelComponente,
  puntosPorConsumo,
  type TipoDePromocion,
  type TratamientoDelCanje,
} from '../src/index.ts';

interface ReglaDeCaso {
  porcentaje_bp: number | null;
  monto_cent: number | null;
  lleva: number | null;
  paga: number | null;
  precio_cent: number | null;
  tope_cent: number | null;
  minimo_cent: number | null;
  producto_ids: number[];
  categoria_ids: number[];
  canales: string[];
  dias: number[];
  hora_desde: string | null;
  hora_hasta: string | null;
}

interface ComponenteDeCaso {
  producto_id: number;
  cantidad_mil: number;
  area_preparacion_id: number | null;
}

type Operacion =
  | {
      operacion: 'combo';
      entrada: {
        precio_cent: number;
        opciones_cent: number[];
        componentes: { cantidad_mil: number; recargo_cent: number; opciones_cent: number[] }[];
      };
    }
  | {
      operacion: 'despliegue_de_combo';
      entrada: {
        cantidad_mil: number;
        area_preparacion_id: number | null;
        componentes: ComponenteDeCaso[];
      };
    }
  | {
      operacion: 'promociones';
      entrada: {
        canal: string;
        lineas: {
          producto_id: number;
          categoria_id: number;
          precio_unit_cent: number;
          extras_cent: number;
          cantidad_mil: number;
          descuento_manual_cent: number;
          agregada_en: string;
        }[];
        promociones: {
          id: number;
          tipo: TipoDePromocion;
          desde: string;
          hasta: string | null;
          regla: ReglaDeCaso;
        }[];
      };
    }
  | { operacion: 'puntos'; entrada: { consumo_cent: number; cent_por_punto: number } }
  | {
      operacion: 'canje';
      entrada: {
        puntos: number;
        valor_punto_cent: number;
        lineas_cent: number[];
        tratamiento: TratamientoDelCanje;
      };
    };

type Caso = Operacion & {
  id: string;
  descripcion: string;
  esperado?: unknown;
  rechazo?: string;
};

const ruta = new URL('../../casos-calculo/casos-calculo.json', import.meta.url);
const OPERACIONES = ['combo', 'despliegue_de_combo', 'promociones', 'puntos', 'canje'];
const casos = (JSON.parse(readFileSync(ruta, 'utf8')) as { casos: Caso[] }).casos.filter(
  ({ operacion }) => OPERACIONES.includes(operacion),
);

function calcular(caso: Operacion): unknown {
  switch (caso.operacion) {
    case 'combo': {
      const { precio_cent, opciones_cent, componentes } = caso.entrada;
      const { precioUnitCent, extrasCent } = calcularCombo(
        precio_cent,
        opciones_cent,
        componentes.map((componente) => ({
          cantidadMil: componente.cantidad_mil,
          recargoCent: componente.recargo_cent,
          opcionesCent: componente.opciones_cent,
        })),
      );
      return { precio_unit_cent: precioUnitCent, extras_cent: extrasCent };
    }
    case 'despliegue_de_combo': {
      const { cantidad_mil, area_preparacion_id, componentes } = caso.entrada;
      return {
        componentes: componentes.map((componente) => ({
          producto_id: componente.producto_id,
          cantidad_mil: cantidadDelComponente(componente.cantidad_mil, cantidad_mil),
          area_preparacion_id: componente.area_preparacion_id ?? area_preparacion_id,
        })),
      };
    }
    case 'promociones': {
      const { canal, lineas, promociones } = caso.entrada;
      const aplicadas = aplicarPromociones(
        canal,
        lineas.map((linea) => ({
          productoId: linea.producto_id,
          categoriaId: linea.categoria_id,
          precioUnitCent: linea.precio_unit_cent,
          extrasCent: linea.extras_cent,
          cantidadMil: linea.cantidad_mil,
          descuentoManualCent: linea.descuento_manual_cent,
          agregadaEn: linea.agregada_en,
        })),
        promociones.map(({ regla, ...promocion }) => ({
          ...promocion,
          regla: {
            porcentajeBp: regla.porcentaje_bp,
            montoCent: regla.monto_cent,
            lleva: regla.lleva,
            paga: regla.paga,
            precioCent: regla.precio_cent,
            topeCent: regla.tope_cent,
            minimoCent: regla.minimo_cent,
            productoIds: regla.producto_ids,
            categoriaIds: regla.categoria_ids,
            canales: regla.canales,
            dias: regla.dias,
            horaDesde: regla.hora_desde,
            horaHasta: regla.hora_hasta,
          },
        })),
      );
      const presentar = ({
        promocionId,
        descuentoCent,
      }: {
        promocionId: number | null;
        descuentoCent: number;
      }) => ({ promocion_id: promocionId, descuento_cent: descuentoCent });
      return {
        promociones: aplicadas.promociones.map(presentar),
        lineas: aplicadas.lineas.map(presentar),
      };
    }
    case 'puntos':
      return { puntos: puntosPorConsumo(caso.entrada.consumo_cent, caso.entrada.cent_por_punto) };
    case 'canje': {
      const { puntos, valor_punto_cent, lineas_cent, tratamiento } = caso.entrada;
      const canje = canjearPuntos(puntos, valor_punto_cent, lineas_cent, tratamiento);
      return {
        puntos_usados: canje.puntosUsados,
        monto_cent: canje.montoCent,
        lineas: canje.descuentoPorLinea,
        por_pagar_cent: canje.porPagarCent,
      };
    }
  }
}

function resolver(caso: Operacion): unknown {
  try {
    return { esperado: calcular(caso) };
  } catch (error) {
    if (error instanceof CalculoInvalido) return { rechazo: error.codigo };
    throw error;
  }
}

it('lee los 50 casos comerciales', () => {
  expect(new Set(casos.map(({ id }) => id)).size).toBe(50);
});

it.each(casos)('$id $descripcion', (caso) => {
  const { esperado, rechazo } = caso;
  expect(resolver(caso)).toStrictEqual(rechazo === undefined ? { esperado } : { rechazo });
});
