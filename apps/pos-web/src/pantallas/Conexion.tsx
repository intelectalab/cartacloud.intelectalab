import { CircleAlert, Cloud, CloudOff, CloudUpload } from 'lucide-react';
import { useAhora, useFoto, useLugar, useSincronizacion } from '../estado/contexto';
import { clases } from '../util/clases';

const UNA_HORA = 3_600_000;

export function Conexion({ alAbrir }: { alAbrir: () => void }) {
  const { cola, rechazos } = useFoto();
  const { local } = useLugar();
  const { enLinea, problema } = useSincronizacion();
  const ahora = useAhora();
  const ventas = cola.filter(({ tipo }) => tipo === 'venta.registrar').length;
  const [primera] = cola;
  const atrasada =
    primera !== undefined &&
    ahora - Date.parse(primera.horaDispositivo) > local.horasSinSubir * UNA_HORA;
  const alerta = atrasada || rechazos.length > 0 || problema === 'revocado';
  const Icono = alerta ? CircleAlert : !enLinea ? CloudOff : cola.length > 0 ? CloudUpload : Cloud;
  const porSubir =
    ventas > 0 ? `${String(ventas)} ${ventas === 1 ? 'venta' : 'ventas'} por subir` : null;
  const texto = enLinea
    ? (porSubir ?? (cola.length > 0 ? 'Subiendo cambios' : 'Todo al día'))
    : ['Sin internet', porSubir].filter(Boolean).join(', ');
  return (
    <button
      type="button"
      className={clases('conexion', alerta ? 'mal' : !enLinea ? 'atencion' : 'bien')}
      aria-label={`${texto}. Ver estado de este equipo`}
      onClick={alAbrir}
    >
      <Icono size={19} aria-hidden />
      <span>{texto}</span>
    </button>
  );
}
