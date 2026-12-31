import { BookOpen } from 'lucide-react';
import { ListaDeRecurso } from '../recursos/ListaDeRecurso';
import { useNombres } from '../recursos/useTodo';

export function ListaDePlatos() {
  const categorias = useNombres('categorias');
  return (
    <ListaDeRecurso
      recurso="productos"
      icono={BookOpen}
      parametros={{ tipo: 'simple' }}
      filtros={[
        {
          id: 'categoria_id',
          nombre: 'Categoría',
          opciones: [...categorias].map(([valor, nombre]) => ({ valor, nombre })),
        },
      ]}
      otrasColumnas={[
        {
          id: 'categoria_id',
          titulo: 'Categoría',
          valor: (plato) => categorias.get(String(plato['categoria_id'])) ?? '–',
        },
      ]}
    />
  );
}
