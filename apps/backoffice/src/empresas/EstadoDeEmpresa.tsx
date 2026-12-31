import { nombreDeEstado, tonoDeEstado } from './empresa';

export const EstadoDeEmpresa = ({ estado }: { estado: string }) => (
  <span className={`insignia insignia-${tonoDeEstado(estado)}`}>{nombreDeEstado(estado)}</span>
);
