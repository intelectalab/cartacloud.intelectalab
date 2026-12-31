import { Guia } from '@panel/ayuda/Guia';
import { Tarjeta } from '@panel/componentes/Tarjeta';
import { PANTALLAS } from './pantallas';

export function Ayuda() {
  return PANTALLAS.map(
    ({ id, nombre, guia }) =>
      guia !== undefined && (
        <Tarjeta key={id} titulo={nombre} explica={guia.proposito}>
          <Guia guia={guia} />
        </Tarjeta>
      ),
  );
}
