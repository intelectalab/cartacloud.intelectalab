import { Check, CloudOff, Plug, Unplug, Wifi } from 'lucide-react';
import { useEffect, useReducer } from 'react';
import { clases, soles } from '../util';
import { estadoInicial, PLATOS, reducir, totalDe } from './ventas';

const ESPERA_AL_SUBIR = 650;

export function Caja() {
  const [estado, enviar] = useReducer(reducir, estadoInicial);
  const { conectado, cuenta, tiras } = estado;
  const pendientes = tiras.filter(({ subida }) => !subida).length;

  useEffect(() => {
    if (!conectado || tiras.length === 0) return;
    const espera = setTimeout(() => {
      enviar({ tipo: 'subir' });
    }, ESPERA_AL_SUBIR);
    return () => {
      clearTimeout(espera);
    };
  }, [conectado, tiras]);

  const aviso = conectado
    ? pendientes > 0
      ? `Subiendo ${String(pendientes)}`
      : 'En línea'
    : pendientes === 0
      ? 'Sin internet'
      : `Sin internet, ${String(pendientes)} por subir`;

  return (
    <div className={clases('caja', !conectado && 'caja-sin-red')}>
      <button
        type="button"
        className="cable"
        aria-pressed={!conectado}
        onClick={() => {
          enviar({ tipo: 'cable' });
        }}
      >
        <span className="cable-hilo" aria-hidden />
        <span className="cable-enchufe" aria-hidden>
          {conectado ? <Plug size={22} /> : <Unplug size={22} />}
        </span>
        <span className="cable-texto">
          {conectado ? 'Desconecta el cable' : 'Vuelve a conectarlo'}
        </span>
      </button>

      <div className="riel" aria-live="polite">
        <span className="solo-lector">{aviso}</span>
        <div className="riel-barra" aria-hidden />
        <ul>
          {tiras.map(({ numero, total, subida }) => (
            <li key={numero} className={clases('tira', subida && 'tira-sube')}>
              <b>B001-{String(numero).padStart(8, '0')}</b>
              <span>{soles(total)}</span>
              <small>
                {subida ? <Check size={13} aria-hidden /> : <CloudOff size={13} aria-hidden />}
                {subida ? 'Subida' : 'Guardada'}
              </small>
            </li>
          ))}
        </ul>
        {tiras.length === 0 && (
          <p>{conectado ? 'Todo está arriba' : 'Cobra: la venta se queda aquí'}</p>
        )}
      </div>

      <figure className="pantalla">
        <div className="pantalla-cabeza">
          <b>Caja 1</b>
          <span className={clases('red', !conectado && 'red-caida')}>
            {conectado ? <Wifi size={15} aria-hidden /> : <CloudOff size={15} aria-hidden />}
            {aviso}
          </span>
        </div>
        <div className="pantalla-cuerpo caja-partes">
          <div className="platos">
            {PLATOS.map(({ nombre, precio }, i) => (
              <button
                key={nombre}
                type="button"
                onClick={() => {
                  enviar({ tipo: 'agregar', plato: i });
                }}
              >
                <span>{nombre}</span>
                <b>{soles(precio)}</b>
              </button>
            ))}
          </div>
          <div className="cuenta">
            <b className="cuenta-mesa">Mesa 6</b>
            <ul>
              {cuenta.map(({ plato, cantidad }) => (
                <li key={plato}>
                  <span>{cantidad}</span>
                  {PLATOS[plato]?.nombre}
                  <b>{soles((PLATOS[plato]?.precio ?? 0) * cantidad)}</b>
                </li>
              ))}
            </ul>
            {cuenta.length === 0 && <p>Toca un plato</p>}
            <div className="cuenta-total">
              Total <b>{soles(totalDe(cuenta))}</b>
            </div>
            <button
              type="button"
              className="cobrar"
              disabled={cuenta.length === 0}
              onClick={() => {
                enviar({ tipo: 'cobrar' });
              }}
            >
              Cobrar
            </button>
          </div>
        </div>
        <figcaption>Pruébalo: es una demostración con datos inventados</figcaption>
      </figure>
    </div>
  );
}
