import { ETAPAS, nombreDeEtapa } from './interesado';

export function Etapa({ estado }: { estado: string }) {
  const tono = ETAPAS.find(({ valor }) => valor === estado)?.tono;
  return <span className={`insignia insignia-${tono ?? 'acento'}`}>{nombreDeEtapa(estado)}</span>;
}
