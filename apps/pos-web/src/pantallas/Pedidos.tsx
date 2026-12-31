import { ReceiptText, ShoppingBag, UtensilsCrossed } from 'lucide-react';
import { Boton } from '../componentes/Boton';
import { Vacio } from '../componentes/Vacio';
import { useAhora, useFoto } from '../estado/contexto';
import { totalesConOfertas } from '../estado/calculos';
import type { Destino } from '../operaciones/cuentas';
import { soles } from '../util/dinero';
import { duracion } from '../util/tiempo';

export function Pedidos({ alAbrir }: { alAbrir: (destino: Destino) => void }) {
  const foto = useFoto();
  const { cuentas } = foto;
  const ahora = useAhora();
  const pedidos = cuentas.filter(({ mesaId }) => mesaId === null);
  return (
    <section className="pedidos">
      <div className="pedidos-nuevos">
        <Boton
          icono={UtensilsCrossed}
          variante="principal"
          grande
          onClick={() => {
            alAbrir({ canal: 'mostrador' });
          }}
        >
          Para comer aquí
        </Boton>
        <Boton
          icono={ShoppingBag}
          grande
          onClick={() => {
            alAbrir({ canal: 'para_llevar' });
          }}
        >
          Para llevar
        </Boton>
      </div>
      {pedidos.length === 0 ? (
        <Vacio icono={ReceiptText} titulo="No hay pedidos abiertos">
          Empieza uno con los botones de arriba.
        </Vacio>
      ) : (
        <ul className="pedidos-lista">
          {pedidos.map((cuenta) => (
            <li key={cuenta.id}>
              <button
                type="button"
                className="pedido-ficha"
                onClick={() => {
                  alAbrir({ cuentaId: cuenta.id });
                }}
              >
                <strong>{cuenta.numeroPedido}</strong>
                <span>
                  {cuenta.canal === 'para_llevar' ? 'Para llevar' : 'Para comer aquí'}
                  <small>{duracion(ahora - Date.parse(cuenta.abiertaEn))}</small>
                </span>
                <em>{soles(totalesConOfertas(foto, cuenta).consumoCent)}</em>
              </button>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}
