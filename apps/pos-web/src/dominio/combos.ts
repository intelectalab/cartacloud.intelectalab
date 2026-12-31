import type {
  ComponenteDeCombo,
  Linea,
  ModificadorElegido,
  Producto,
  SustitutoDeCombo,
} from '../datos/tipos';

type Eleccion = Pick<Linea, 'modificadores' | 'componentes'>;

export interface OpcionDelCombo {
  producto: Producto;
  recargoCent: number;
}
export interface PuestoDelCombo {
  componente: ComponenteDeCombo;
  opciones: OpcionDelCombo[];
}

export function puestosDelCombo(
  comboId: number,
  componentes: readonly ComponenteDeCombo[],
  sustitutos: readonly SustitutoDeCombo[],
  productos: readonly Producto[],
): PuestoDelCombo[] {
  const opcion = (productoId: number, recargoCent: number): OpcionDelCombo[] =>
    productos.filter(({ id }) => id === productoId).map((producto) => ({ producto, recargoCent }));
  return componentes
    .filter((componente) => componente.comboId === comboId)
    .sort((a, b) => a.orden - b.orden || a.id - b.id)
    .map((componente) => ({
      componente,
      opciones: [
        ...opcion(componente.productoId, 0),
        ...sustitutos
          .filter(({ componenteId }) => componenteId === componente.id)
          .flatMap(({ productoId, recargoCent }) => opcion(productoId, recargoCent)),
      ],
    }));
}

const suyos = ({ modificadores }: Eleccion, componenteId?: string): ModificadorElegido[] =>
  modificadores.filter(({ lineaComponenteId }) => lineaComponenteId === componenteId);

const ids = (elegidos: readonly ModificadorElegido[]) =>
  elegidos.map(({ modificadorId, nombre, precioCent }) => [modificadorId, nombre, precioCent]);

export const eleccionDe = (linea: Eleccion): unknown[] => [
  ids(suyos(linea)),
  linea.componentes.map(({ id, componenteId, productoId, recargoCent }) => [
    componenteId,
    productoId,
    recargoCent,
    ids(suyos(linea, id)),
  ]),
];

export const eleccionEnTexto = (linea: Eleccion): string[] => [
  ...linea.componentes.map(({ id, nombre, cantidadMil }) =>
    [
      cantidadMil === 1000 ? nombre : `${String(cantidadMil / 1000)} ${nombre}`,
      ...suyos(linea, id).map((elegido) => elegido.nombre),
    ].join(', '),
  ),
  ...suyos(linea).map(({ nombre }) => nombre),
];

export const platosParaCocina = (linea: Eleccion) =>
  linea.componentes.map(({ id, nombre, cantidadMil, areaPreparacionId }) => ({
    texto: nombre,
    cantidad_mil: cantidadMil,
    area_preparacion_id: areaPreparacionId,
    modificadores: suyos(linea, id).map((elegido) => elegido.nombre),
  }));

export const opcionesDeLaLinea = (linea: Eleccion): ModificadorElegido[] => suyos(linea);

export function eleccionConIds(linea: Eleccion) {
  const nuevos = new Map(linea.componentes.map(({ id }) => [id, crypto.randomUUID()]));
  return {
    modificadores: linea.modificadores.map(({ lineaComponenteId, ...elegido }) => ({
      id: crypto.randomUUID(),
      ...elegido,
      ...(lineaComponenteId === undefined
        ? {}
        : { lineaComponenteId: nuevos.get(lineaComponenteId) }),
    })),
    ...(linea.componentes.length === 0
      ? {}
      : {
          componentes: linea.componentes.map((componente) => ({
            ...componente,
            id: nuevos.get(componente.id),
          })),
        }),
  };
}
