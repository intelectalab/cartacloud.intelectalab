import type { Escritura } from '../datos/base';
import { ErrorDelPos } from '../datos/error-del-pos';
import type { ModificadorElegido, PlatoDelCombo } from '../datos/tipos';
import { elegirOpciones, gruposDelProducto } from '../dominio/carta';
import { puestosDelCombo } from '../dominio/combos';
import { leerTodos } from './puesto';

export interface EleccionDelCombo {
  componenteId: number;
  productoId: number;
  modificadores: number[];
}

export async function armarCombo(
  escritura: Escritura,
  comboId: number,
  elecciones: readonly EleccionDelCombo[] = [],
): Promise<{ componentes: PlatoDelCombo[]; modificadores: ModificadorElegido[] }> {
  const puestos = puestosDelCombo(
    comboId,
    await leerTodos(escritura, 'combo_componente'),
    await leerTodos(escritura, 'combo_sustituto'),
    await leerTodos(escritura, 'producto'),
  );
  if (puestos.length === 0) throw new ErrorDelPos('producto_no_disponible');
  const agotados = (await leerTodos(escritura, 'agotado')).map(({ productoId }) => productoId);
  const relaciones = await leerTodos(escritura, 'producto_modificador_grupo');
  const grupos = await leerTodos(escritura, 'modificador_grupo');
  const modificadores = await leerTodos(escritura, 'modificador');
  const elegidos = puestos.map(({ componente, opciones }) => {
    const eleccion = elecciones.find(({ componenteId }) => componenteId === componente.id);
    const opcion = opciones.find(
      ({ producto }) => producto.id === (eleccion?.productoId ?? componente.productoId),
    );
    if (opcion === undefined) throw new ErrorDelPos('opciones_invalidas');
    const { producto, recargoCent } = opcion;
    if (agotados.includes(producto.id)) {
      throw new ErrorDelPos('producto_agotado', { producto: producto.nombre });
    }
    const suyos = elegirOpciones(
      gruposDelProducto(producto.id, relaciones, grupos, modificadores),
      eleccion?.modificadores ?? [],
    );
    if (suyos === null) throw new ErrorDelPos('opciones_invalidas');
    const id = crypto.randomUUID();
    return {
      plato: {
        id,
        componenteId: componente.id,
        productoId: producto.id,
        nombre: producto.nombre,
        cantidadMil: componente.cantidadMil,
        recargoCent,
        areaPreparacionId: producto.areaPreparacionId,
      },
      modificadores: suyos.map((elegido) => ({ ...elegido, lineaComponenteId: id })),
    };
  });
  return {
    componentes: elegidos.map(({ plato }) => plato),
    modificadores: elegidos.flatMap((elegido) => elegido.modificadores),
  };
}
