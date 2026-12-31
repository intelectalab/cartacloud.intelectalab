import { useAvisar } from '../componentes/Avisos';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { fechaCorta, soles } from '../util/formato';
import type { Precio } from './tipos';

export function AnularPrecio({
  precio,
  alCerrar,
  alTerminar,
}: {
  precio: Precio;
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const avisar = useAvisar();
  return (
    <ConfirmarConMotivo
      titulo="Anular el precio programado"
      aceptar="Anular"
      ruta={`/v1/precios/${String(precio.id)}/anulacion`}
      alCerrar={alCerrar}
      alTerminar={() => {
        avisar('bien', 'El precio programado quedó anulado.');
        alTerminar();
      }}
    >
      {soles(precio.precio_cent)} ya no empezará el {fechaCorta(precio.vigente_desde)}. Sigue el
      precio actual.
    </ConfirmarConMotivo>
  );
}
