import { conNinguno, ListaDesplegable } from '../componentes/ListaDesplegable';
import { useFiltros } from '../estructura/filtros';
import {
  estaArchivado,
  nombreDe,
  nuevo,
  RECURSOS,
  type Fila,
  type NombreDeRecurso,
} from './recursos';
import { useTodo } from './useTodo';

export function Relacion({
  recurso: clave,
  nombre,
  valor,
  invalida,
  version,
  alElegir,
  opcional = false,
  acepta = () => true,
  alCrear,
}: {
  recurso: NombreDeRecurso;
  nombre: string;
  valor: string;
  invalida: boolean;
  version: number;
  alElegir: (valor: string) => void;
  opcional?: boolean;
  acepta?: ((fila: Fila) => boolean) | undefined;
  alCrear?: (() => void) | undefined;
}) {
  const recurso = RECURSOS[clave];
  const { local } = useFiltros();
  const parametros = { local_id: recurso.porLocal ? local : null };
  const consulta = useTodo(clave, parametros, version);
  const filas = (consulta.tipo === 'lista' ? consulta.datos : []).filter(
    (fila) => String(fila.id) === valor || (!estaArchivado(recurso, fila) && acepta(fila)),
  );
  const sinOpciones = {
    sin_ruta: 'Todavía no hay opciones',
    cargando: 'Cargando',
    error: 'No pudimos cargar las opciones. Cierra e inténtalo de nuevo.',
    lista: `Todavía no hay ${recurso.plural}`,
  }[consulta.tipo];
  return (
    <ListaDesplegable
      nombre={nombre}
      valor={valor === '' ? null : valor}
      invalida={invalida}
      opciones={conNinguno(
        filas.map((fila) => ({ valor: String(fila.id), nombre: nombreDe(recurso, fila) })),
        opcional && valor !== '',
      )}
      sinOpciones={sinOpciones}
      alElegir={alElegir}
      {...(alCrear ? { crear: { texto: nuevo(recurso), alCrear } } : {})}
    />
  );
}
