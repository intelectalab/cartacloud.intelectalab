const REPORTES = ['reporte.operativo', 'reporte.financiero'];
const CONFIGURAR = ['configuracion.editar'];

const PANTALLAS: Record<string, readonly string[]> = {
  resumen: ['reporte.operativo'],
  ventas: ['reporte.operativo'],
  caja: [...REPORTES, 'dispositivo.registrar'],
  anulaciones: ['reporte.operativo'],
  insumos: ['inventario.mover', 'inventario.contar', 'compra.registrar', 'receta.editar'],
  personal: ['personal.programar', 'propina.liquidar', 'recargo.liquidar'],
  eventos: CONFIGURAR,
  clientes: CONFIGURAR,
  red: ['cadena.comparar', 'franquicia.gestionar', 'cocina_central.gestionar'],
  impacto: ['reporte.operativo'],
  personalizacion: CONFIGURAR,
};

const SECCIONES: Record<string, readonly string[]> = {
  'carta.margen': ['reporte.financiero'],
  'carta.costos': ['receta.ver_costo'],
  'carta.platos': ['catalogo.editar'],
  'carta.categorias': ['catalogo.editar'],
  'carta.opciones': ['catalogo.editar'],
  'carta.precios': ['precio.editar'],
  'carta.agotados': ['agotado.marcar'],
  'configuracion.equipos': ['dispositivo.registrar'],
  'configuracion.usuarios': ['usuario.gestionar'],
  'configuracion.roles': ['rol.gestionar'],
};

const TAMBIEN: Record<string, string> = {
  'carta.precios': 'catalogo.editar',
  'carta.agotados': 'catalogo.editar',
};

const DE_CADA_LOCAL = new Set(
  ['salon', 'cocina', 'cajas', 'equipos', 'canales', 'recargo', 'metas'].map(
    (una) => `configuracion.${una}`,
  ),
);

export function permite(
  capacidades: ReadonlySet<string>,
  pantalla: string,
  deEmpresa: ReadonlySet<string> = capacidades,
): boolean {
  if (pantalla === 'autoayuda' || pantalla === 'cuenta') return true;
  if (pantalla === 'configuracion' || pantalla === 'carta') {
    const suyas = Object.keys(SECCIONES).filter((una) => una.startsWith(`${pantalla}.`));
    return (
      suyas.some((una) => permite(capacidades, una, deEmpresa)) ||
      (pantalla === 'configuracion' && CONFIGURAR.some((una) => capacidades.has(una)))
    );
  }
  const [base = ''] = pantalla.split('.');
  const necesarias = SECCIONES[pantalla] ?? PANTALLAS[base] ?? CONFIGURAR;
  const tambien = TAMBIEN[pantalla];
  const soloDeEmpresa =
    base === 'personalizacion' ||
    base === 'clientes' ||
    (base === 'configuracion' && !DE_CADA_LOCAL.has(pantalla));
  const suyas = soloDeEmpresa ? deEmpresa : capacidades;
  return (
    necesarias.some((una) => suyas.has(una)) && (tambien === undefined || capacidades.has(tambien))
  );
}
