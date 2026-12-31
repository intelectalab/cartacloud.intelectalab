import type { Filtro } from '../componentes/tabla/Tabla';
import { useNombres } from '../recursos/useTodo';

export function useFiltroDeProveedor(): Filtro[] {
  const nombres = useNombres('proveedores');
  return nombres.size === 0
    ? []
    : [
        {
          id: 'proveedor_id',
          nombre: 'Proveedor',
          opciones: [...nombres].map(([valor, nombre]) => ({ valor, nombre })),
        },
      ];
}
