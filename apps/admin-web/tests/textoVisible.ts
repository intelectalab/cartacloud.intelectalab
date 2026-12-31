const INTERNOS = [
  /\bCC-\d+/,
  /\bP-\d+/,
  /\bADR-\d+/i,
  /\/v\d+\//,
  /\b[a-z]+\.[a-z]+_[a-z_]+\b/,
  /\b(mesa|pedido|venta|turno|catalogo|precio|receta|inventario|compra|personal|reporte|usuario|rol|configuracion|cadena|datos)\.[a-z]+\b/,
  /\b[a-z]+_(id|cent|bp|mil|mc|en)\b/,
  /\b(maqueta|demo|prototipo|API|endpoint|backend|frontend|servidor|base de datos|undefined|null|NaN)\b/i,
  /datos de (ejemplo|prueba)/i,
  /próximamente/i,
  /pendiente de/i,
  /\bversión \d/i,
];

export const tieneTextoInterno = (texto: string): string | null =>
  INTERNOS.map((regla) => regla.exec(texto)?.[0]).find((hallado) => hallado !== undefined) ?? null;

export function textoVisible(documento: Document): string {
  const partes = [documento.title];
  const recorrido = documento.createTreeWalker(documento.body, NodeFilter.SHOW_TEXT);
  while (recorrido.nextNode()) partes.push(recorrido.currentNode.nodeValue ?? '');
  for (const elemento of documento.body.querySelectorAll('*')) {
    for (const atributo of ['aria-label', 'title', 'placeholder', 'alt']) {
      partes.push(elemento.getAttribute(atributo) ?? '');
    }
  }
  return partes.join('\n');
}
