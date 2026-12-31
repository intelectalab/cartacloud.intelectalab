import { ConIndice } from '../estructura/ConIndice';
import { SECCIONES } from '../personalizacion/secciones';

export const Personalizacion = () => (
  <ConIndice base="personalizacion" nombre="Secciones de personalización" entradas={SECCIONES} />
);
