import { AA_ELEMENTO, AA_TEXTO, corregir, luminancia, mejorTinta, mezclar } from './contraste';
import { LETRAS, type Marca, type Tema } from './marca';

const BASE = {
  claro: { fondo: '#f4f6f9', superficie: '#ffffff' },
  oscuro: { fondo: '#10161e', superficie: '#18212c' },
};
const MENU_OSCURO = '#141b24';
const NOCHE = '#0a0f16';
const ROJO = '#e0262b';
const LUMINANCIA_MAXIMA_DEL_MENU = 0.03;

function menuPara(color: string, tema: Tema): string {
  if (tema === 'claro') return color;
  let menu = color;
  for (let parte = 0; luminancia(menu) > LUMINANCIA_MAXIMA_DEL_MENU && parte <= 1; parte += 0.02) {
    menu = mezclar(color, MENU_OSCURO, parte);
  }
  return menu;
}

export function variablesDeMarca(marca: Marca, tema: Tema) {
  const { fondo, superficie } = BASE[tema];
  const masExigente = tema === 'claro' ? fondo : superficie;
  const principal = corregir(marca.colores.principal, masExigente, AA_ELEMENTO);
  const acento = corregir(marca.colores.acento, masExigente, AA_TEXTO);
  const acentoSuave = mezclar(acento, superficie, 0.86);
  const menu = menuPara(marca.colores.menu, tema);
  const sobreMenu = mejorTinta(menu);
  const menuActivo = corregir(marca.colores.principal, menu, AA_ELEMENTO);
  const escena = mezclar(marca.colores.principal, NOCHE, tema === 'claro' ? 0.2 : 0.7);
  const letra = LETRAS[marca.letra];
  return {
    '--fondo': fondo,
    '--superficie': superficie,
    '--principal': principal,
    '--principal-fuerte': mezclar(principal, mejorTinta(principal), 0.14),
    '--sobre-principal': mejorTinta(principal),
    '--acento': acento,
    '--acento-suave': acentoSuave,
    '--acento-en-suave': corregir(acento, acentoSuave, AA_TEXTO),
    '--menu': menu,
    '--sobre-menu': sobreMenu,
    '--sobre-menu-tenue': corregir(mezclar(sobreMenu, menu, 0.3), menu, AA_TEXTO),
    '--menu-borde': mezclar(menu, sobreMenu, 0.13),
    '--menu-sobrevuelo': mezclar(menu, sobreMenu, 0.07),
    '--menu-activo': menuActivo,
    '--menu-activo-texto': mejorTinta(menuActivo),
    '--escena': escena,
    '--sobre-escena': mejorTinta(escena),
    '--detalle': corregir(ROJO, escena, AA_ELEMENTO),
    '--letra-titulos': letra.titulos,
    '--letra-texto': letra.texto,
  };
}

export function menuEsOscuro(marca: Marca, tema: Tema): boolean {
  return mejorTinta(menuPara(marca.colores.menu, tema)) === '#ffffff';
}
