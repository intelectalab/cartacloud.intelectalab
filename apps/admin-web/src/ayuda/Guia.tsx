import { ChevronRight } from 'lucide-react';
import { Link } from 'react-router';
import { puedeVer, useSesion } from '../estructura/sesion';
import { useMarca } from '../marca/contexto';
import { conVocabulario } from '../marca/vocabulario';
import type { GuiaDePantalla } from './guias';

const seccionDe = (destino: string) => destino.slice(1).replace('/', '.');

export function Guia({
  guia,
  conProposito,
  alNavegar,
}: {
  guia: GuiaDePantalla;
  conProposito?: boolean;
  alNavegar?: () => void;
}) {
  const { marca } = useMarca();
  const sesion = useSesion();
  const t = (texto: string) => conVocabulario(texto, marca.trato);
  return (
    <div className="guia">
      {conProposito && <p className="guia-proposito">{t(guia.proposito)}</p>}
      {guia.tareas.map(({ titulo, pasos }) => (
        <section key={titulo}>
          <h3>{t(titulo)}</h3>
          <ol className="guia-pasos">
            {pasos.map(({ icono: Icono, texto }) => (
              <li key={texto}>
                <span className="guia-icono">
                  <Icono size={20} strokeWidth={1.7} aria-hidden />
                </span>
                {t(texto)}
              </li>
            ))}
          </ol>
        </section>
      ))}
      <section>
        <h3>También influye</h3>
        <div className="guia-reglas">
          {guia.reglas.map(({ icono: Icono, texto, destino }) =>
            destino !== undefined && puedeVer(sesion, seccionDe(destino)) ? (
              <Link key={texto} to={destino} onClick={alNavegar}>
                <Icono size={18} aria-hidden />
                {t(texto)}
                <ChevronRight size={17} aria-hidden />
              </Link>
            ) : (
              <p key={texto}>
                <Icono size={18} aria-hidden />
                {t(texto)}
              </p>
            ),
          )}
        </div>
      </section>
    </div>
  );
}
