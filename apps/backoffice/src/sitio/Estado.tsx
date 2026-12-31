import { ESTADOS, type Resumen } from './documento';

export const Estado = ({ estado }: { estado: Resumen['estado'] }) => (
  <span className={`insignia insignia-${ESTADOS[estado].tono}`}>{ESTADOS[estado].nombre}</span>
);
