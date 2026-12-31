import type { Borrador } from '../formulario/campos';
import { esColor } from './contraste';
import { LETRAS, type CampoDeColor, type Letra, type Marca } from './marca';

export const textoDe = (borrador: Borrador, clave: string): string | undefined => {
  const valor = borrador[clave];
  return typeof valor === 'string' && valor.trim() !== '' ? valor : undefined;
};

export function marcaDesde(borrador: Borrador, base: Marca): Marca {
  const color = (campo: CampoDeColor) => {
    const elegido = textoDe(borrador, campo);
    return elegido !== undefined && esColor(elegido) ? elegido : base.colores[campo];
  };
  const letra = textoDe(borrador, 'letra');
  const trato = textoDe(borrador, 'trato');
  return {
    nombre: textoDe(borrador, 'nombre') ?? base.nombre,
    logoClaro: textoDe(borrador, 'logo_claro') ?? base.logoClaro,
    logoOscuro: textoDe(borrador, 'logo_oscuro') ?? base.logoOscuro,
    favicon: textoDe(borrador, 'favicon') ?? base.favicon,
    letra: letra !== undefined && letra in LETRAS ? (letra as Letra) : base.letra,
    trato: trato === 'comensal' || trato === 'cliente' ? trato : base.trato,
    colores: { principal: color('principal'), acento: color('acento'), menu: color('menu') },
  };
}
