const esObjeto = (valor: unknown): valor is Record<string, unknown> =>
  typeof valor === 'object' && valor !== null;

export function hayCambios(inicial: unknown, actual: unknown): boolean {
  if (Object.is(inicial, actual)) return false;
  if (!esObjeto(inicial) || !esObjeto(actual)) return true;
  if (Array.isArray(inicial) !== Array.isArray(actual)) return true;
  if (Array.isArray(inicial) && Array.isArray(actual) && inicial.length !== actual.length) {
    return true;
  }
  const claves = new Set([...Object.keys(inicial), ...Object.keys(actual)]);
  return [...claves].some((clave) => hayCambios(inicial[clave], actual[clave]));
}
