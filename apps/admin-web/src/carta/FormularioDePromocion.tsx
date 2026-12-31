import { RUTAS } from '../api/rutas';
import { useSesion } from '../estructura/sesion';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { hoyEnLima } from '../util/fechas';
import {
  camposDePromocion,
  comoFormulario,
  comoPromocion,
  type Promocion,
} from './reglaDePromocion';

export function FormularioDePromocion({
  promocion,
  alCerrar,
  alTerminar,
}: {
  promocion?: Promocion;
  alCerrar: () => void;
  alTerminar: (respuesta: unknown) => void;
}) {
  const { locales } = useSesion();
  const usada = (promocion?.usos ?? 0) > 0;
  const { ruta } = RUTAS.promociones;
  return (
    <FormularioCorto
      titulo={promocion === undefined ? 'Nueva promoción' : `Editar ${promocion.nombre}`}
      campos={(borrador) => camposDePromocion(borrador, locales, usada)}
      inicial={
        promocion === undefined
          ? { tipo: 'porcentaje', desde: hoyEnLima() }
          : comoFormulario(promocion)
      }
      metodo={promocion === undefined ? 'crear' : 'modificar'}
      ruta={promocion === undefined ? ruta : `${ruta}/${String(promocion.id)}`}
      hecho="La promoción quedó guardada."
      cuerpoDe={(valores) => comoPromocion(valores, usada)}
      alCerrar={alCerrar}
      alTerminar={alTerminar}
    >
      {usada && (
        <p className="nota">
          Ya se usó en ventas. Para dar otro descuento, archívala y crea una nueva.
        </p>
      )}
    </FormularioCorto>
  );
}
