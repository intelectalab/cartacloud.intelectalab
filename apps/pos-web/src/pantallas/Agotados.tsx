import { Search, Soup } from 'lucide-react';
import { useState } from 'react';
import { Hoja } from '../componentes/Hoja';
import { Vacio } from '../componentes/Vacio';
import { useFoto, useHacer, usePersona } from '../estado/contexto';
import { cambiarAgotado } from '../operaciones/agotados';
import { contieneTexto } from '../util/texto';

export function Agotados({ alCerrar }: { alCerrar: () => void }) {
  const { carta } = useFoto();
  const persona = usePersona();
  const { hacer } = useHacer();
  const [buscado, setBuscado] = useState('');
  const [agotadosAlAbrir] = useState(
    () => new Set(carta.agotado.map(({ productoId }) => productoId)),
  );
  const agotados = new Set(carta.agotado.map(({ productoId }) => productoId));
  const conVariantes = new Set(carta.producto.map(({ varianteDeId }) => varianteDeId));
  const nombres = new Map(carta.producto.map(({ id, nombre }) => [id, nombre]));
  const platos = carta.producto
    .filter(({ id }) => !conVariantes.has(id))
    .map((producto) => {
      const padre = producto.varianteDeId === null ? undefined : nombres.get(producto.varianteDeId);
      return { id: producto.id, nombre: [padre, producto.nombre].filter(Boolean).join(', ') };
    })
    .filter(({ nombre }) => contieneTexto(nombre, buscado))
    .sort(
      (a, b) =>
        Number(agotadosAlAbrir.has(b.id)) - Number(agotadosAlAbrir.has(a.id)) ||
        a.nombre.localeCompare(b.nombre, 'es'),
    );
  return (
    <Hoja titulo="Platos agotados" alCerrar={alCerrar}>
      <label className="buscador">
        <Search size={18} aria-hidden />
        <input
          type="search"
          aria-label="Buscar plato"
          placeholder="Buscar plato"
          value={buscado}
          onChange={(evento) => {
            setBuscado(evento.target.value);
          }}
        />
      </label>
      {platos.length === 0 ? (
        <Vacio icono={Soup} titulo="No hay platos con ese nombre" />
      ) : (
        <ul className="interruptores">
          {platos.map(({ id, nombre }) => (
            <li key={id}>
              <button
                type="button"
                role="switch"
                aria-checked={!agotados.has(id)}
                aria-label={nombre}
                onClick={() => {
                  void hacer((puesto) =>
                    cambiarAgotado(puesto, persona.id, {
                      productoId: id,
                      agotado: !agotados.has(id),
                    }),
                  );
                }}
              >
                <span>{nombre}</span>
                <small>{agotados.has(id) ? 'Agotado' : 'Disponible'}</small>
                <i aria-hidden />
              </button>
            </li>
          ))}
        </ul>
      )}
    </Hoja>
  );
}
