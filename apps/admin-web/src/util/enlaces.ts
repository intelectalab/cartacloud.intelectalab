export function esDireccionSegura(direccion: string): boolean {
  try {
    return ['https:', 'http:'].includes(new URL(direccion, location.origin).protocol);
  } catch {
    return false;
  }
}
