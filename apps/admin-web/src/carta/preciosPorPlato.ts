import type { Precio } from './tipos';

export interface PreciosDeUnPlato {
  producto: number;
  actual: Precio | null;
  proximo: Precio | null;
}

export function preciosPorPlato(precios: readonly Precio[]): PreciosDeUnPlato[] {
  const delMasNuevo = precios.toSorted(
    (a, b) => Date.parse(b.vigente_desde) - Date.parse(a.vigente_desde) || b.id - a.id,
  );
  return [...Map.groupBy(delMasNuevo, ({ producto_id }) => producto_id)].map(
    ([producto, suyos]) => ({
      producto,
      actual: suyos.find(({ programado }) => !programado) ?? null,
      proximo: suyos.findLast(({ programado }) => programado) ?? null,
    }),
  );
}
