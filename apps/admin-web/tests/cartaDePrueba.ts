import type { Peticion } from './ejemplos';

type Registro = Record<string, unknown> & { id: number };

const responder = (cuerpo: unknown, estado = 200) =>
  new Response(JSON.stringify(cuerpo), { status: estado });
const hecho = () => new Response(null, { status: 204 });

const NOMBRES = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];

export function crearCartaDePrueba() {
  let siguiente = 500;
  const nuevoId = () => siguiente++;
  const producto = (id: number, nombre: string, otros: Record<string, unknown> = {}): Registro => ({
    id,
    nombre,
    categoria_id: 1,
    variante_de_id: null,
    descripcion: null,
    codigo_sunat: null,
    afectacion_igv: '10',
    area_preparacion_id: 1,
    tanda_sugerida: 'fondo',
    aplica_icbper: false,
    activo: true,
    ...otros,
  });
  const opcion = (nombre: string, precio_cent: number, activo = true): Registro => ({
    id: nuevoId(),
    nombre,
    precio_cent,
    activo,
  });
  const tablas: Record<string, Registro[]> = {
    categorias: [
      { id: 1, nombre: 'Fondos', orden: 1, activa: true },
      { id: 2, nombre: 'Bebidas', orden: 2, activa: true },
      { id: 3, nombre: 'Postres', orden: 3, activa: false },
    ],
    'areas-preparacion': [
      {
        id: 1,
        local_id: 1,
        nombre: 'Cocina caliente',
        umbral_alerta_seg: 600,
        umbral_critico_seg: 1200,
        usa_pantalla: true,
        activa: true,
      },
    ],
    productos: [
      ...NOMBRES.map((letra, i) => producto(i + 1, `Plato ${letra}`, { activo: letra !== 'H' })),
      producto(9, 'Plato A, medio', { variante_de_id: 1 }),
    ],
    'modificador-grupos': [
      {
        id: 1,
        nombre: 'Término',
        minimo: 1,
        maximo: 1,
        activo: true,
        modificadores: [opcion('Tres cuartos', 0), opcion('Bien cocido', 0)],
      },
      {
        id: 2,
        nombre: 'Extras',
        minimo: 0,
        maximo: 3,
        activo: true,
        modificadores: [opcion('Huevo', 300), opcion('Palta', 450, false)],
      },
    ],
    'listas-precio': [
      { id: 1, nombre: 'Salón', canal: 'salon', local_id: null },
      { id: 2, nombre: 'Delivery', canal: 'delivery', local_id: 1 },
    ],
    agotados: [{ id: 1, local_id: 2, producto_id: 1, desde: '2026-12-30T18:00:00+00:00' }],
  };
  const precio = (
    lista: number,
    plato: number,
    precio_cent: number,
    vigente_desde: string,
    programado = false,
  ) => ({
    id: nuevoId(),
    lista_precio_id: lista,
    producto_id: plato,
    precio_cent,
    vigente_desde,
    programado,
  });
  let precios = [
    precio(1, 1, 3200, '2026-12-01T05:00:00+00:00'),
    precio(1, 1, 2900, '2026-06-01T05:00:00+00:00'),
    precio(1, 1, 3500, '2027-02-01T05:00:00+00:00', true),
    precio(2, 1, 3600, '2026-12-01T05:00:00+00:00'),
    precio(1, 2, 4850, '2026-12-01T05:00:00+00:00'),
  ];
  const grupos = new Map([[1, [1, 2]]]);
  const nombreDe = ({ nombre }: Registro) => (typeof nombre === 'string' ? nombre : '');
  const deLaTabla = (tabla: string, id: unknown) =>
    tablas[tabla]?.find((fila) => fila.id === Number(id));

  const verProducto = (fila: Registro) => ({
    ...fila,
    variantes: tablas['productos']?.filter((otro) => otro['variante_de_id'] === fila.id),
    grupos: (grupos.get(fila.id) ?? []).map((id) => deLaTabla('modificador-grupos', id)),
    precios: (tablas['listas-precio'] ?? []).flatMap(({ id, nombre }) => {
      const vigente = precios.find(
        (uno) => uno.lista_precio_id === id && uno.producto_id === fila.id && !uno.programado,
      );
      return vigente === undefined
        ? []
        : [{ lista_precio_id: id, lista: nombre, precio_cent: vigente.precio_cent }];
    }),
  });
  const ver = (tabla: string, fila: Registro) =>
    responder(tabla === 'productos' ? verProducto(fila) : fila);

  function leer(tabla: string, id: string | undefined, sub: string | undefined, q: Peticion) {
    const { parametros } = q;
    if (sub === 'precios') {
      return responder({
        datos: precios.filter(
          (uno) =>
            uno.lista_precio_id === Number(id) &&
            (parametros['producto_id'] === undefined ||
              uno.producto_id === Number(parametros['producto_id'])),
        ),
        siguiente_cursor: null,
      });
    }
    if (id !== undefined) {
      const fila = deLaTabla(tabla, id);
      return fila && ver(tabla, fila);
    }
    return responder({
      datos: tablas[tabla]?.filter(
        (fila) =>
          nombreDe(fila)
            .toLowerCase()
            .includes((parametros['q'] ?? '').toLowerCase()) &&
          ['local_id', 'categoria_id'].every(
            (campo) => parametros[campo] === undefined || String(fila[campo]) === parametros[campo],
          ),
      ),
      siguiente_cursor: null,
    });
  }

  function cambiar(tabla: string, id: string | undefined, sub: string | undefined, cuerpo: object) {
    const datos = cuerpo as Record<string, unknown>;
    if (id === undefined) {
      const inicial = tabla === 'agotados' ? { desde: '2026-12-30T20:00:00+00:00' } : {};
      const activo = tabla === 'categorias' ? { activa: true } : { activo: true };
      const nueva: Registro = { ...inicial, ...activo, ...datos, id: nuevoId() };
      if (Array.isArray(nueva['modificadores'])) {
        nueva['modificadores'] = (
          nueva['modificadores'] as { nombre: string; precio_cent: number }[]
        ).map((una) => opcion(una.nombre, una.precio_cent));
      }
      tablas[tabla]?.push(nueva);
      return responder(tabla === 'productos' ? verProducto(nueva) : nueva, 201);
    }
    if (sub === 'precios') {
      const desde = datos['vigente_desde'];
      const nuevo = precio(
        Number(id),
        Number(datos['producto_id']),
        Number(datos['precio_cent']),
        typeof desde === 'string' ? desde : '2026-12-30T20:00:00+00:00',
        typeof desde === 'string',
      );
      precios = [nuevo, ...precios];
      return responder(nuevo, 201);
    }
    const fila = deLaTabla(tabla, id);
    if (fila === undefined) return undefined;
    if (sub === undefined) {
      Object.assign(fila, datos);
      return ver(tabla, fila);
    }
    if (sub === 'retiro') {
      tablas[tabla] = tablas[tabla]?.filter((otra) => otra !== fila) ?? [];
      return hecho();
    }
    if (sub === 'modificadores') {
      const nueva = opcion(String(datos['nombre']), Number(datos['precio_cent']));
      (fila['modificadores'] as Registro[]).push(nueva);
      return responder(nueva, 201);
    }
    if (sub === 'modificador-grupos') {
      grupos.set(fila.id, datos['grupos'] as number[]);
      return ver(tabla, fila);
    }
    fila['activa' in fila ? 'activa' : 'activo'] = sub === 'alta';
    return hecho();
  }

  return (peticion: Peticion): Response | undefined => {
    const [, , tabla = '', id, sub] = peticion.ruta.split('/');
    const cuerpo = peticion.cuerpo ?? {};
    if (tabla === 'precios') {
      precios = precios.filter((uno) => uno.id !== Number(id));
      return hecho();
    }
    if (tabla === 'modificadores') {
      const suya = tablas['modificador-grupos']
        ?.flatMap((grupo) => grupo['modificadores'] as Registro[])
        .find((una) => una.id === Number(id));
      if (suya === undefined) return undefined;
      if (sub === undefined) Object.assign(suya, cuerpo);
      else suya['activo'] = sub === 'alta';
      return sub === undefined ? responder(suya) : hecho();
    }
    if (tablas[tabla] === undefined) return undefined;
    return peticion.metodo === 'GET'
      ? leer(tabla, id, sub, peticion)
      : cambiar(tabla, id, sub, cuerpo);
  };
}
