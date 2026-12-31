import type { Fila } from '../recursos/recursos';

export interface Asignacion {
  id: number;
  rol_id: number;
  rol: string;
  local_id: number | null;
  local: string | null;
}

export type Persona = Fila & {
  nombre: string;
  puesto: string | null;
  usuario_pos: string;
  documento: string | null;
  telefono: string | null;
  activo: boolean;
  asignaciones: Asignacion[];
  tiene_pin: boolean;
  pide_pin: boolean | null;
  autoriza_lo_propio: boolean | null;
  correo: string | null;
};

export type Rol = Fila & {
  nombre: string;
  de_fabrica: boolean;
  tope_descuento_bp: number;
  tope_cortesia_cent: number;
  tope_faltante_cent: number;
  pide_pin: boolean;
  autoriza_lo_propio: boolean;
  sin_tope: string[];
  activo: boolean;
  capacidades: string[];
};

export interface Permiso {
  codigo: string;
  grupo: string;
  descripcion: string;
  sensible: boolean;
  alcance: 'local' | 'empresa' | 'ambos';
}
