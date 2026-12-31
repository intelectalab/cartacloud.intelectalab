import { LayoutGrid, Split } from 'lucide-react';
import { useState, type CSSProperties } from 'react';
import { Segmentos } from '../componentes/Segmentos';
import { Vacio } from '../componentes/Vacio';
import type { Cuenta, Mesa } from '../datos/tipos';
import { totalesConOfertas } from '../estado/calculos';
import { useAhora, useAmbientes, useFoto } from '../estado/contexto';
import type { Destino } from '../operaciones/cuentas';
import { clases } from '../util/clases';
import { soles } from '../util/dinero';
import { duracion } from '../util/tiempo';

const VUELTA_MS = 2 * 3_600_000;

function estadoDe(cuentas: readonly Cuenta[]): { clave: string; nombre: string } {
  if (cuentas.length === 0) return { clave: 'libre', nombre: 'Libre' };
  return cuentas.some(({ porCobrarDesde }) => porCobrarDesde !== null)
    ? { clave: 'por-cobrar', nombre: 'Por cobrar' }
    : { clave: 'ocupada', nombre: 'Ocupada' };
}

export function FiguraDeMesa({
  mesa,
  cuentas,
  ahora,
  elegida,
  alElegir,
}: {
  mesa: Mesa;
  cuentas: readonly Cuenta[];
  ahora: number;
  elegida?: boolean;
  alElegir: () => void;
}) {
  const foto = useFoto();
  const { clave, nombre } = estadoDe(cuentas);
  const [primera] = cuentas;
  const consumo = cuentas.reduce(
    (suma, cuenta) => suma + totalesConOfertas(foto, cuenta).consumoCent,
    0,
  );
  const tiempo = primera ? Math.max(0, ahora - Date.parse(primera.abiertaEn)) : 0;
  return (
    <button
      type="button"
      className={clases('mesa', `mesa-${mesa.forma}`, `mesa-${clave}`)}
      aria-pressed={elegida}
      style={{ '--vuelta': Math.min(1, tiempo / VUELTA_MS) } as CSSProperties}
      aria-label={`Mesa ${String(mesa.numero)}, ${nombre}${primera ? `, ${soles(consumo)}, ${duracion(tiempo)}` : ''}`}
      onClick={alElegir}
    >
      <span className="mesa-tablero">
        <strong>{mesa.numero}</strong>
        {primera ? <em>{soles(consumo)}</em> : null}
      </span>
      <span className="mesa-pie">
        <i />
        {nombre}
        {primera && <time>{duracion(tiempo)}</time>}
        {cuentas.length > 1 && <Split size={14} aria-label="Cuenta dividida" />}
      </span>
    </button>
  );
}

export function Salon({ alAbrir }: { alAbrir: (destino: Destino) => void }) {
  const { carta, cuentas, equipo } = useFoto();
  const ambientes = useAmbientes();
  const ahora = useAhora();
  const [elegido, setElegido] = useState<number | null>(null);
  const ambiente = ambientes.find(({ id }) => id === elegido) ?? ambientes[0];
  if (ambiente === undefined) {
    return (
      <Vacio
        icono={LayoutGrid}
        titulo={equipo?.cajaId == null ? 'Este local no tiene mesas' : 'Esta caja no tiene mesas'}
      >
        {equipo?.cajaId == null
          ? 'Agrégalas en el panel, en Red.'
          : 'Asigna un ambiente a esta caja en el panel, o vende desde Pedidos.'}
      </Vacio>
    );
  }
  const mesas = carta.mesa
    .filter(({ ambienteId }) => ambienteId === ambiente.id)
    .sort((a, b) => a.posY - b.posY || a.posX - b.posX || a.numero - b.numero);
  return (
    <section className="salon">
      {ambientes.length > 1 && (
        <Segmentos
          nombre="Ambientes"
          opciones={ambientes.map(({ id, nombre }) => ({ valor: id, nombre }))}
          valor={ambiente.id}
          alElegir={setElegido}
        />
      )}
      <h1 className="solo-lector">{ambiente.nombre}</h1>
      <div key={ambiente.id} className="mesas">
        {mesas.map((mesa) => {
          const suyas = cuentas.filter(({ mesaId }) => mesaId === mesa.id);
          const [primera] = suyas;
          return (
            <FiguraDeMesa
              key={mesa.id}
              mesa={mesa}
              cuentas={suyas}
              ahora={ahora}
              alElegir={() => {
                alAbrir(primera ? { cuentaId: primera.id } : { canal: 'salon', mesaId: mesa.id });
              }}
            />
          );
        })}
      </div>
    </section>
  );
}
