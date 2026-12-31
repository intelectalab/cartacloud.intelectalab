import { SECCIONES } from '../configuracion/secciones';
import { ConIndice } from '../estructura/ConIndice';

export const Configuracion = () => (
  <ConIndice base="configuracion" nombre="Secciones de configuración" entradas={SECCIONES} />
);
