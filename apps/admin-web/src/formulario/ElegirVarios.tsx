import { X } from 'lucide-react';
import { Boton } from '../componentes/Boton';
import { ListaDesplegable, type Opcion } from '../componentes/ListaDesplegable';
import { useTodo } from '../recursos/useTodo';
import { estaArchivado, nombreDe, RECURSOS, type NombreDeRecurso } from '../recursos/recursos';
import { elegidosEn } from './compuestos';

interface Propiedades {
  id: string;
  nombre: string;
  valor: string;
  alCambiar: (valor: string) => void;
}

export function ElegirVarios({
  id,
  nombre,
  valor,
  opciones,
  alCambiar,
}: Propiedades & { opciones: readonly Opcion[] }) {
  const elegidos = new Set(elegidosEn(valor));
  return (
    <div id={id} className="varios" role="group" aria-label={nombre}>
      {opciones.map((opcion) => {
        const elegida = elegidos.has(opcion.valor);
        return (
          <button
            key={opcion.valor}
            type="button"
            aria-pressed={elegida}
            onClick={() => {
              alCambiar(
                opciones
                  .map((una) => una.valor)
                  .filter((una) => (una === opcion.valor ? !elegida : elegidos.has(una)))
                  .join(','),
              );
            }}
          >
            {opcion.nombre}
          </button>
        );
      })}
    </div>
  );
}

export function ElegirDeLaLista({
  id,
  nombre,
  valor,
  recurso: clave,
  alCambiar,
}: Propiedades & { recurso: NombreDeRecurso }) {
  const recurso = RECURSOS[clave];
  const consulta = useTodo(clave);
  const filas = consulta.tipo === 'lista' ? consulta.datos : [];
  const elegidos = elegidosEn(valor);
  const nombreDelElegido = (elegido: string) => {
    const fila = filas.find((una) => String(una.id) === elegido);
    return fila === undefined ? 'Cargando' : nombreDe(recurso, fila);
  };
  return (
    <div className="de-la-lista">
      <ListaDesplegable
        id={id}
        nombre={nombre}
        valor={null}
        sinElegir={`Agregar ${recurso.singular}`}
        sinOpciones={consulta.tipo === 'cargando' ? 'Cargando' : `No quedan ${recurso.plural}`}
        opciones={filas
          .filter((fila) => !estaArchivado(recurso, fila) && !elegidos.includes(String(fila.id)))
          .map((fila) => ({ valor: String(fila.id), nombre: nombreDe(recurso, fila) }))}
        alElegir={(nuevo) => {
          alCambiar([...elegidos, nuevo].join(','));
        }}
      />
      {elegidos.length > 0 && (
        <ul className="renglones">
          {elegidos.map((elegido) => (
            <li key={elegido}>
              <span className="recortado">{nombreDelElegido(elegido)}</span>
              <Boton
                icono={X}
                nombre={`Quitar ${nombreDelElegido(elegido)}`}
                variante="tenue"
                onClick={() => {
                  alCambiar(elegidos.filter((otro) => otro !== elegido).join(','));
                }}
              />
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
