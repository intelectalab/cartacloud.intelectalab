import type { Peticion } from './ejemplos';

const responder = (cuerpo: unknown, estado = 200) =>
  new Response(JSON.stringify(cuerpo), { status: estado });
const hecho = () => new Response(null, { status: 204 });
const pagina = (datos: unknown[]) => responder({ datos, siguiente_cursor: null });

type Registro = Record<string, unknown>;

const EXISTENCIAS = [
  ['Pollo', 2000000, 1500000, 'normal', 3700000],
  ['Limón', -500, 3000, 'negativo', 0],
].map(([nombre, cantidad_mil, stock_minimo_mil, estado, valor], i) => ({
  id: i + 1,
  nombre,
  unidad_consumo: 'g',
  unidad_compra: 'kg',
  factor_conversion: 1000,
  stock_minimo_mil,
  cantidad_mil,
  estado,
  costo_promedio_mc: 1850,
  valor_cent: valor,
}));

export function crearInsumosDePrueba() {
  let conteo: Registro | null = null;
  const contados = new Map<number, number>();
  const recetas = new Map<string, Registro[]>();
  const verConteo = () => ({
    ...conteo,
    lineas: [...contados].map(([insumo_id, contado_mil]) => ({
      insumo_id,
      nombre: insumo_id === 1 ? 'Ají amarillo' : `Insumo de prueba ${String(insumo_id)}`,
      unidad_consumo: 'g',
      contado_mil,
      diferencia_mil: conteo?.['declarado_en'] == null ? null : contado_mil - 5000,
      valor_cent: conteo?.['declarado_en'] == null ? null : -100,
      causa: null,
    })),
  });

  const receta = (dueno: string, { metodo, parametros, cuerpo }: Peticion) => {
    const suyas = recetas.get(dueno) ?? [];
    if (metodo === 'POST') {
      recetas.set(dueno, [...suyas, cuerpo as Registro]);
      return responder({ version: { id: suyas.length + 1, numero: suyas.length + 1 } }, 201);
    }
    const numero = Number(parametros['numero'] ?? suyas.length);
    const elegida = suyas[numero - 1];
    if (elegida === undefined) return responder({ version: null, alergenos: [], costo: null });
    const conLocal = parametros['local_id'] !== undefined;
    return responder({
      version: {
        id: numero,
        numero,
        vigente: numero === suyas.length,
        vigente_desde: '2026-12-30T15:00:00+00:00',
        rendimiento_mil: elegida['rendimiento_mil'] ?? 1000,
        procedimiento: elegida['procedimiento'] ?? null,
        ingredientes: (elegida['ingredientes'] as Registro[]).map((linea) => ({
          ...linea,
          nombre: `Insumo de prueba ${String(linea['insumo_id'])}`,
          unidad_consumo: 'g',
          es_preparacion: false,
          cantidad_bruta_mil: 312500,
          costo_mc: conLocal ? 578125 : null,
        })),
      },
      alergenos: ['Gluten'],
      costo: conLocal ? { costo_mc: 578125, costo_unit_mc: 578125, sin_costo: [] } : null,
    });
  };

  return (peticion: Peticion): Response | undefined => {
    const { metodo, ruta, cuerpo, parametros } = peticion;
    const camino = ruta.replace('/v1/', '');
    const [, dueno = '', versiones] =
      /^((?:productos|insumos)\/\d+)\/receta(\/versiones)?$/.exec(camino) ?? [];
    if (dueno !== '') {
      if (versiones === undefined) return receta(dueno, peticion);
      return pagina(
        (recetas.get(dueno) ?? [])
          .map((_, i) => ({
            id: i + 1,
            numero: i + 1,
            vigente_desde: '2026-12-30T15:00:00+00:00',
            creado_por: 'Persona de prueba',
          }))
          .reverse(),
      );
    }
    if (/^insumos\/\d+\/kardex$/.test(camino)) {
      return pagina([
        {
          id: 1,
          creado_en: '2026-12-30T15:00:00+00:00',
          tipo: 'compra',
          cantidad_mil: 2000000,
          costo_unit_mc: 1850,
          saldo_mil: 2000000,
        },
      ]);
    }
    if (camino === 'reportes/existencias') {
      return responder({
        insumos: 2,
        por_comprar: 1,
        en_negativo: 1,
        valor_cent: 3700000,
        por_modo: [
          { modo: 'receta', insumos: 2, ejemplos: ['Limón', 'Pollo'] },
          { modo: 'conteo', insumos: 1, ejemplos: ['Aceite'] },
          { modo: 'ninguna', insumos: 0, ejemplos: [] },
        ],
      });
    }
    if (camino === 'reportes/mermas')
      return responder({
        registros: 1,
        costo_cent: 4850,
        por_clase: [
          { clase: 'preparacion', registros: null, costo_cent: 14550, parte_bp: 7500 },
          { clase: 'almacen', registros: 1, costo_cent: 4850, parte_bp: 2500 },
          { clase: 'servicio', registros: 0, costo_cent: 0, parte_bp: 0 },
        ],
      });
    if (camino === 'existencias') {
      const filas = EXISTENCIAS.filter(
        ({ estado }) => parametros['por_comprar'] !== 'true' || estado !== 'normal',
      );
      return pagina(filas);
    }
    if (camino === 'alergenos') return pagina([{ id: 1, nombre: 'Gluten' }]);
    if (camino === 'proveedores' && metodo === 'GET') {
      return pagina([{ id: 7, razon_social: 'Avícola de prueba', dias_credito: 0, activo: true }]);
    }
    if (camino === 'recepciones') {
      return metodo === 'POST'
        ? responder({ id: 40 }, 201)
        : pagina([
            {
              id: 40,
              proveedor: 'Avícola de prueba',
              tipo_comprobante: 'factura',
              doc_proveedor: 'F001-20',
              total_cent: 4956,
              recibido_en: '2026-12-30T15:00:00+00:00',
            },
          ]);
    }
    if (camino === 'recepciones/40') {
      return responder({
        id: 40,
        proveedor: 'Avícola de prueba',
        tipo_comprobante: 'factura',
        doc_proveedor: 'F001-20',
        total_cent: 4956,
        recibido_en: '2026-12-30T15:00:00+00:00',
        recibido_por: 'Persona de prueba',
        lineas: [
          {
            id: 1,
            insumo_id: 1,
            nombre: 'Pollo',
            unidad_compra: 'kg',
            cantidad_compra_mil: 2000,
            precio_unit_compra_cent: 2478,
            igv_unit_compra_cent: 378,
            da_credito_fiscal: true,
            costo_unit_compra_cent: 2100,
          },
        ],
        alertas: [
          {
            insumo_id: 1,
            nombre: 'Pollo',
            unidad_compra: 'kg',
            variacion_bp: 1350,
            costo_anterior_cent: 1850,
            costo_nuevo_cent: 2100,
            platos: [
              {
                producto_id: 1,
                nombre: 'Plato A',
                margen_antes_bp: 6200,
                margen_despues_bp: 5800,
              },
            ],
          },
        ],
      });
    }
    if (camino === 'mermas' || camino === 'producciones') {
      return metodo === 'POST' ? responder({ id: 1 }, 201) : pagina([]);
    }
    if (camino === 'conteos') {
      if (metodo === 'GET') return pagina(conteo === null ? [] : [conteo]);
      conteo = {
        id: 5,
        local_id: 1,
        estado: 'contando',
        iniciado_en: '2026-12-30T15:00:00+00:00',
        iniciado_por: 'Persona de prueba',
        declarado_en: null,
        cerrado_en: null,
      };
      return responder({ id: 5 }, 201);
    }
    if (camino === 'conteos/5') return responder(verConteo());
    if (camino === 'conteos/5/anotaciones') {
      const { lineas } = cuerpo as { lineas: { insumo_id: number; contado_mil: number }[] };
      lineas.forEach(({ insumo_id, contado_mil }) => contados.set(insumo_id, contado_mil));
      return hecho();
    }
    if (camino === 'conteos/5/declaracion') {
      conteo = { ...conteo, declarado_en: '2026-12-30T16:00:00+00:00' };
      return hecho();
    }
    if (camino === 'conteos/5/cierre') {
      conteo = { ...conteo, estado: 'cerrado', cerrado_en: '2026-12-30T16:10:00+00:00' };
      return hecho();
    }
    if (camino === 'reportes/margen-carta') {
      return responder({
        lista_precio_id: Number(parametros['lista_precio_id'] ?? 1),
        listas: [
          { id: 1, nombre: 'Salón' },
          { id: 2, nombre: 'Delivery' },
        ],
        platos: [
          {
            producto_id: 1,
            nombre: 'Plato A',
            categoria: 'Fondos',
            precio_cent: parametros['lista_precio_id'] === '2' ? 4000 : 3500,
            valor_venta_cent: 3167,
            con_receta: true,
            costo_cent: 1200,
            contribucion_cent: 1967,
            margen_bp: 6211,
            sin_costo: [],
          },
          {
            producto_id: 2,
            nombre: 'Plato B',
            categoria: 'Fondos',
            precio_cent: 2500,
            valor_venta_cent: 2262,
            con_receta: true,
            costo_cent: null,
            contribucion_cent: null,
            margen_bp: null,
            sin_costo: ['Limón'],
          },
          {
            producto_id: 3,
            nombre: 'Plato C',
            categoria: null,
            precio_cent: 1500,
            valor_venta_cent: 1357,
            con_receta: false,
            costo_cent: null,
            contribucion_cent: null,
            margen_bp: null,
            sin_costo: [],
          },
        ],
      });
    }
    return undefined;
  };
}
