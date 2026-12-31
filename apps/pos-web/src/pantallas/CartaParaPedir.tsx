import { Search, SearchX } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { useAvisar } from '../componentes/avisar';
import { Vacio } from '../componentes/Vacio';
import type { Categoria } from '../datos/tipos';
import type { PlatoDeCarta } from '../estado/calculos';
import { clases } from '../util/clases';
import { soles } from '../util/dinero';

const sinTildes = (texto: string): string =>
  texto
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase();

function precioDe({ precioCent, presentaciones }: PlatoDeCarta): string {
  if (presentaciones.length === 0) return soles(precioCent ?? 0);
  return `Desde ${soles(Math.min(...presentaciones.map((una) => una.precioCent ?? Infinity)))}`;
}

const estaAgotado = ({ agotado, presentaciones }: PlatoDeCarta): boolean =>
  presentaciones.length === 0 ? agotado : presentaciones.every((una) => una.agotado);

export function CartaParaPedir({
  platos,
  categorias,
  cabeza,
  alElegir,
}: {
  platos: readonly PlatoDeCarta[];
  categorias: readonly Categoria[];
  cabeza: ReactNode;
  alElegir: (plato: PlatoDeCarta) => void;
}) {
  const avisar = useAvisar();
  const [busca, setBusca] = useState('');
  const [elegida, setElegida] = useState<number | null>(null);
  const conPlatos = categorias
    .filter(({ id }) => platos.some(({ producto }) => producto.categoriaId === id))
    .sort((a, b) => a.orden - b.orden);
  const categoriaId = elegida ?? conPlatos[0]?.id;
  const texto = sinTildes(busca.trim());
  const visibles = platos.filter(({ producto }) =>
    texto === ''
      ? producto.categoriaId === categoriaId
      : sinTildes(producto.nombre).includes(texto),
  );
  return (
    <section className="carta" aria-label="Carta">
      <div className="carta-cabeza">
        {cabeza}
        <label className="buscador">
          <Search size={19} aria-hidden />
          <input
            type="search"
            placeholder="Buscar un plato"
            aria-label="Buscar un plato"
            value={busca}
            onChange={(evento) => {
              setBusca(evento.target.value);
            }}
          />
        </label>
      </div>
      <nav className="categorias" aria-label="Categorías">
        {conPlatos.map(({ id, nombre }) => (
          <button
            key={id}
            type="button"
            aria-pressed={texto === '' && id === categoriaId}
            onClick={() => {
              setBusca('');
              setElegida(id);
            }}
          >
            {nombre}
          </button>
        ))}
      </nav>
      {visibles.length === 0 ? (
        <Vacio icono={SearchX} titulo={texto === '' ? 'La carta está vacía' : 'Sin resultados'}>
          {texto === ''
            ? 'Agrega platos con precio en el panel.'
            : 'Prueba con otra parte del nombre.'}
        </Vacio>
      ) : (
        <div key={texto === '' ? categoriaId : 'busca'} className="platos">
          {visibles.map((plato) => {
            const agotado = estaAgotado(plato);
            return (
              <button
                key={plato.producto.id}
                type="button"
                className={clases('plato-ficha', agotado && 'plato-agotado')}
                aria-disabled={agotado || undefined}
                onClick={() => {
                  if (agotado) avisar('nota', `${plato.producto.nombre} está agotado`);
                  else alElegir(plato);
                }}
              >
                <span>{plato.producto.nombre}</span>
                <em>{agotado ? 'Agotado' : precioDe(plato)}</em>
              </button>
            );
          })}
        </div>
      )}
    </section>
  );
}
