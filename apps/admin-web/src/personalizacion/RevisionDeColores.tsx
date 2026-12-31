import { CircleAlert, CircleCheck } from 'lucide-react';
import { Boton } from '../componentes/Boton';
import type { Borrador } from '../formulario/campos';
import { useMarca } from '../marca/contexto';
import { marcaDesde } from '../marca/desde';
import { revisarColores } from '../marca/revision';

export function RevisionDeColores({
  borrador,
  cambiar,
}: {
  borrador: Borrador;
  cambiar: (clave: string, valor: string) => void;
}) {
  const { marca } = useMarca();
  return (
    <ul className="revision" aria-label="Lectura de los colores" aria-live="polite">
      {revisarColores(marcaDesde(borrador, marca).colores).map(
        ({ campo, uso, razon, cumple, propuesta }) => (
          <li key={campo} className={cumple ? 'bien' : 'atencion'}>
            {cumple ? <CircleCheck size={18} aria-hidden /> : <CircleAlert size={18} aria-hidden />}
            <span>
              {uso}
              <small>
                {cumple ? 'Se lee bien' : 'Cuesta leerlo'}:{' '}
                {(Math.floor(razon * 10) / 10).toFixed(1)} de 4.5
              </small>
            </span>
            {!cumple && (
              <Boton
                onClick={() => {
                  cambiar(campo, propuesta);
                }}
              >
                <i className="muestra" style={{ background: propuesta }} aria-hidden />
                Usar corregido
              </Boton>
            )}
          </li>
        ),
      )}
    </ul>
  );
}
