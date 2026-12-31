import { Unplug } from 'lucide-react';
import { Vacio } from './Estados';

export function PantallaCaida() {
  return (
    <section className="tarjeta">
      <Vacio
        icono={Unplug}
        titulo="Esta pantalla dejó de funcionar"
        accion={
          <button
            type="button"
            className="boton boton-principal"
            onClick={() => {
              location.reload();
            }}
          >
            Volver a cargar
          </button>
        }
      >
        Vuelve a cargar la página. Si sigue igual, avisa a soporte.
      </Vacio>
    </section>
  );
}
