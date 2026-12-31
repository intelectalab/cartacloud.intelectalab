import { Clock, CloudAlert, MonitorX } from 'lucide-react';
import { estadoDelReloj } from '../dominio/reloj';
import { useAhora, useFoto, useLugar, useSincronizacion, useTienda } from '../estado/contexto';

const UNA_HORA = 3_600_000;

export function AvisosFijos() {
  const { reloj, cola, revocado } = useFoto();
  const { local } = useLugar();
  const { problema } = useSincronizacion();
  const { parametros } = useTienda().puesto;
  const ahora = useAhora();
  const hora = estadoDelReloj(reloj, ahora, parametros);
  const [primera] = cola;
  const atrasada =
    primera !== undefined &&
    ahora - Date.parse(primera.horaDispositivo) > local.horasSinSubir * UNA_HORA;
  return (
    <>
      {revocado && (
        <p className="franja franja-mal" role="alert">
          <MonitorX size={18} aria-hidden />
          Este equipo ya no pertenece a esta caja. Lo pendiente se sube, pero no registres ventas
          nuevas aquí.
        </p>
      )}
      {problema === 'sin_acceso' && (
        <p className="franja franja-mal" role="alert">
          <MonitorX size={18} aria-hidden />
          CartaCloud no reconoce este equipo. Avisa a quien administra la empresa; tus ventas siguen
          guardadas aquí.
        </p>
      )}
      {hora !== 'bien' && (
        <p
          className={`franja ${hora === 'bloquea' ? 'franja-mal' : 'franja-atencion'}`}
          role="alert"
        >
          <Clock size={18} aria-hidden />
          {hora === 'bloquea'
            ? 'La hora de este equipo no es correcta y no se puede cobrar. Corrígela en los ajustes del equipo.'
            : 'La hora de este equipo está un poco desfasada. Corrígela antes de que impida cobrar.'}
        </p>
      )}
      {atrasada && (
        <p className="franja franja-mal" role="alert">
          <CloudAlert size={18} aria-hidden />
          Hay ventas sin subir desde hace más de {local.horasSinSubir} horas. Conecta a internet
          para que lleguen a SUNAT a tiempo.
        </p>
      )}
    </>
  );
}
