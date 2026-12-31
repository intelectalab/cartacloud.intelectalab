import {
  aplicarPromociones,
  type LineaPromocionable,
  type PromocionPorAplicar,
} from '@cartacloud/dominio-ts';
import type { Cuenta, Linea, Producto, Promocion, PromocionAplicada } from '../datos/tipos';
import { momentoEn } from './fechas';

export interface Ofertas {
  promociones: (PromocionPorAplicar & Pick<Promocion, 'nombre' | 'requiereCupon'>)[];
  categorias: ReadonlyMap<number, number>;
  zona: string;
}

interface LineaSinPromocion extends Pick<
  LineaPromocionable,
  'precioUnitCent' | 'extrasCent' | 'descuentoManualCent'
> {
  linea: Linea;
}

export function ofertasDe(
  promociones: readonly Promocion[],
  productos: readonly Producto[],
  zona: string,
): Ofertas {
  return {
    zona,
    categorias: new Map(productos.map(({ id, categoriaId }) => [id, categoriaId])),
    promociones: promociones
      .filter(({ disponibles, usosPorCliente }) => disponibles !== 0 && usosPorCliente === null)
      .map(({ id, nombre, tipo, regla, requiereCupon, desde, hasta }) => ({
        id,
        nombre,
        tipo,
        regla,
        requiereCupon,
        desde: momentoEn(new Date(desde), zona),
        hasta: hasta === null ? null : momentoEn(new Date(hasta), zona),
      })),
  };
}

export function promocionesPara(
  { canal = 'salon', cupones = [] }: Partial<Pick<Cuenta, 'canal' | 'cupones'>>,
  lineas: readonly LineaSinPromocion[],
  ofertas?: Ofertas,
): { promociones: PromocionAplicada[]; porLinea: number[] } {
  const cuponDe = (id: number) =>
    cupones.find(({ promocionId }) => promocionId === id)?.cuponId ?? null;
  const vigentes = (ofertas?.promociones ?? []).filter(
    ({ id, requiereCupon }) => !requiereCupon || cuponDe(id) !== null,
  );
  if (ofertas === undefined || vigentes.length === 0 || lineas.length === 0) {
    return { promociones: [], porLinea: [] };
  }
  const aplicadas = aplicarPromociones(
    canal,
    lineas.map(({ linea, ...importes }) => ({
      ...importes,
      productoId: linea.productoId,
      categoriaId: ofertas.categorias.get(linea.productoId) ?? 0,
      cantidadMil: linea.cantidadMil,
      agregadaEn: momentoEn(new Date(linea.agregadoEn), ofertas.zona),
    })),
    vigentes,
  );
  return {
    porLinea: aplicadas.lineas.map(({ descuentoCent }) => descuentoCent),
    promociones: aplicadas.promociones.map(({ promocionId, descuentoCent }) => {
      const promocion = vigentes.find(({ id }) => id === promocionId);
      return {
        promocionId,
        cuponId: promocion?.requiereCupon ? cuponDe(promocionId) : null,
        nombre: promocion?.nombre ?? '',
        descuentoCent,
        lineas: aplicadas.lineas.flatMap((parte, i) =>
          parte.promocionId === promocionId && parte.descuentoCent > 0
            ? [{ lineaId: lineas[i]?.linea.id ?? '', descuentoCent: parte.descuentoCent }]
            : [],
        ),
      };
    }),
  };
}
