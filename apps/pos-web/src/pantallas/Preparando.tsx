import { Boton } from '../componentes/Boton';
import { useSincronizacion, useTienda } from '../estado/contexto';
import { Marco } from './Marco';

export function Preparando() {
  const { motor } = useTienda();
  const { trabajando, enLinea } = useSincronizacion();
  return (
    <Marco
      titulo="Preparando este equipo"
      detalle={
        trabajando || enLinea
          ? 'Estamos guardando la carta, las mesas y los precios en este equipo.'
          : 'Conecta este equipo a internet para guardar la carta. Después funcionará sin conexión.'
      }
    >
      <div className={trabajando ? 'avance' : 'avance avance-quieto'} role="status">
        <span className="solo-lector">{trabajando ? 'Descargando' : 'En espera'}</span>
      </div>
      <Boton
        grande
        ancho
        motivo={trabajando ? 'Ya se está descargando' : null}
        onClick={() => {
          void motor.sincronizar();
        }}
      >
        Reintentar
      </Boton>
    </Marco>
  );
}
