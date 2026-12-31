import logoClaro from '../imagenes/logo-claro.png';
import logoOscuro from '../imagenes/logo-oscuro.png';
import favicon from '../imagenes/favicon.svg';

export type CampoDeColor = 'principal' | 'acento' | 'menu';
export type Letra = 'poppins' | 'inter' | 'nunito' | 'montserrat';
export type Trato = 'cliente' | 'comensal';
export type Tema = 'claro' | 'oscuro';

export interface Marca {
  nombre: string;
  logoClaro: string;
  logoOscuro: string;
  favicon: string;
  letra: Letra;
  colores: Record<CampoDeColor, string>;
  trato: Trato;
}

export const MARCA_DE_FABRICA: Marca = {
  nombre: 'CartaCloud',
  logoClaro,
  logoOscuro,
  favicon,
  letra: 'poppins',
  colores: { principal: '#1e2936', acento: '#1e4c8a', menu: '#ffffff' },
  trato: 'cliente',
};

export const LETRAS: Record<Letra, { nombre: string; titulos: string; texto: string }> = {
  poppins: {
    nombre: 'Poppins con Inter',
    titulos: "'Poppins', system-ui, sans-serif",
    texto: "'Inter Variable', system-ui, sans-serif",
  },
  inter: {
    nombre: 'Inter',
    titulos: "'Inter Variable', system-ui, sans-serif",
    texto: "'Inter Variable', system-ui, sans-serif",
  },
  nunito: {
    nombre: 'Nunito',
    titulos: "'Nunito Variable', system-ui, sans-serif",
    texto: "'Nunito Variable', system-ui, sans-serif",
  },
  montserrat: {
    nombre: 'Montserrat',
    titulos: "'Montserrat Variable', system-ui, sans-serif",
    texto: "'Montserrat Variable', system-ui, sans-serif",
  },
};
