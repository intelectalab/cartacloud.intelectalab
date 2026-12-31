import { useParams } from 'react-router';
import { useLectura } from '../api';
import { Espera } from '../piezas/Espera';
import { Marco } from '../piezas/Marco';
import type { Portal } from '../tipos';

const CADA_MS = 5_000;

const Columna = ({ titulo, codigos }: { titulo: string; codigos: string[] }) => (
  <section>
    <h2>{titulo}</h2>
    <ul>
      {codigos.map((codigo) => (
        <li key={codigo}>{codigo}</li>
      ))}
    </ul>
  </section>
);

export function Listos() {
  const { codigo = '' } = useParams();
  const { datos: portal, problema, volver } = useLectura<Portal>(`/enlaces/${codigo}`);
  const { datos, problema: corte } = useLectura<{ preparando: string[]; listos: string[] }>(
    portal ? `/enlaces/${codigo}/listos` : null,
    CADA_MS,
  );
  if (portal === undefined || datos === undefined) {
    return <Espera problema={problema ?? corte} volver={volver} />;
  }
  return (
    <Marco lugar={portal}>
      {corte && (
        <p className="aviso" role="status">
          Sin conexión. Puede faltar algún pedido.
        </p>
      )}
      <main className="listos" aria-live="polite">
        <Columna titulo="Preparando" codigos={datos.preparando} />
        <Columna titulo="Listos para recoger" codigos={datos.listos} />
      </main>
    </Marco>
  );
}
