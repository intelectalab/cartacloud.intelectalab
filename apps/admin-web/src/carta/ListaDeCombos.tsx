import { UtensilsCrossed } from 'lucide-react';
import { ListaDeRecurso } from '../recursos/ListaDeRecurso';
import { useNombres } from '../recursos/useTodo';

export function ListaDeCombos() {
  const categorias = useNombres('categorias');
  return (
    <ListaDeRecurso
      recurso="combos"
      icono={UtensilsCrossed}
      otrasColumnas={[
        {
          id: 'categoria_id',
          titulo: 'Categoría',
          valor: (combo) => categorias.get(String(combo['categoria_id'])) ?? '–',
        },
      ]}
    />
  );
}
