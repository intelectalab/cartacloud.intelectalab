import type { Fila } from '../recursos/recursos';

export interface GrupoDelPlato {
  id: number;
  nombre: string;
  minimo: number;
  maximo: number;
}

export type Plato = Fila & {
  tipo?: string;
  nombre: string;
  categoria_id: number;
  variante_de_id: number | null;
  descripcion: string | null;
  area_preparacion_id: number | null;
  activo: boolean;
  variantes: { id: number; nombre: string; activo: boolean }[];
  grupos: GrupoDelPlato[];
  precios: { lista_precio_id: number; lista: string; precio_cent: number }[];
};

export type Opcion = Fila & { nombre: string; precio_cent: number; activo: boolean };

export type Grupo = Fila & GrupoDelPlato & { activo: boolean; modificadores: Opcion[] };

export type ListaDePrecio = Fila & {
  nombre: string;
  canal: string | null;
  local_id: number | null;
};

export interface Precio {
  id: number;
  lista_precio_id: number;
  producto_id: number;
  precio_cent: number;
  vigente_desde: string;
  programado: boolean;
}

export type Agotado = Fila & { local_id: number; producto_id: number; desde: string };

export type Combo = Fila &
  Pick<
    Plato,
    'nombre' | 'categoria_id' | 'descripcion' | 'area_preparacion_id' | 'activo' | 'precios'
  > & {
    componentes: {
      id: number;
      producto_id: number;
      nombre: string;
      activo: boolean;
      area_preparacion_id: number | null;
      cantidad_mil: number;
      sustitutos: { producto_id: number; nombre: string; activo: boolean; recargo_cent: number }[];
    }[];
  };
