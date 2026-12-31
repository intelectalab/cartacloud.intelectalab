import type { ProblemaDeApi } from '@panel/api/problema';
import { QrCode, WifiOff } from 'lucide-react';

export const NoEsta = () => (
  <main className="aviso-grande">
    <QrCode size={40} aria-hidden />
    <h1>Este enlace no abre ninguna carta</h1>
    <p>Escanea otra vez el código o pide ayuda al personal.</p>
  </main>
);

export function Espera({
  problema,
  volver,
}: {
  problema: ProblemaDeApi | undefined;
  volver: () => void;
}) {
  if (problema === undefined) {
    return (
      <main className="cargando" aria-busy="true">
        <span className="solo-lector">Cargando</span>
        <i />
        <i />
        <i />
      </main>
    );
  }
  if (problema.estado === 404) return <NoEsta />;
  return (
    <main className="aviso-grande">
      <WifiOff size={40} aria-hidden />
      <h1>{problema.titulo}</h1>
      <p>{problema.detalle}</p>
      <button type="button" className="accion" onClick={volver}>
        Intentar de nuevo
      </button>
    </main>
  );
}

export const Aviso = ({ problema }: { problema: ProblemaDeApi | null }) =>
  problema && (
    <div className="aviso aviso-mal" role="alert">
      <strong>{problema.titulo}</strong>
      <p>{problema.detalle}</p>
    </div>
  );
