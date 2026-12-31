import {
  ArrowRightLeft,
  Banknote,
  ChefHat,
  Merge,
  Percent,
  Printer,
  ReceiptText,
  Split,
} from 'lucide-react';
import { Boton } from '../componentes/Boton';
import { Vacio } from '../componentes/Vacio';
import type { Cuenta, Linea } from '../datos/tipos';
import { valorizarCuenta } from '../estado/calculos';
import { useAhora, useFoto, useHacer, usePersona, useTienda } from '../estado/contexto';
import { totalesDe } from '../dominio/totales';
import { pedirLaCuenta } from '../operaciones/cuentas';
import { soles } from '../util/dinero';
import type { AccionDeCuenta } from './Pedido';

export const cantidadDe = ({ cantidadMil }: Linea): string => String(cantidadMil / 1000);

const SIN_IMPRESORA =
  'Todavía no se puede imprimir desde este equipo. Muestra la cuenta en pantalla.';
const SIN_COCINA =
  'Todavía no se envían pedidos a cocina desde aquí. Avísale a tu equipo de cocina.';

export function DetalleDeCuenta({
  titulo,
  cuenta,
  hermanas,
  alElegirCuenta,
  alTocarLinea,
  alActuar,
}: {
  titulo: string;
  cuenta: Cuenta | undefined;
  hermanas: readonly Cuenta[];
  alElegirCuenta: (cuenta: Cuenta) => void;
  alTocarLinea: (linea: Linea) => void;
  alActuar: (accion: AccionDeCuenta) => void;
}) {
  const foto = useFoto();
  const persona = usePersona();
  const ahora = useAhora();
  const { parametros } = useTienda().puesto;
  const { hacer } = useHacer();
  const puede = (capacidad: string) => persona.capacidades.includes(capacidad);
  if (cuenta === undefined) {
    return (
      <div className="cuenta-interior">
        <h1>{titulo}</h1>
        <Vacio icono={ReceiptText} titulo="Aún no hay platos">
          Toca un plato de la carta para agregarlo.
        </Vacio>
      </div>
    );
  }
  const totales = totalesDe(cuenta);
  const valorizada = valorizarCuenta(foto, cuenta, 0, ahora, parametros);
  const recargoCent = valorizada?.recargoCent ?? 0;
  const unidas = foto.carta.mesa.filter(({ id }) => cuenta.mesasUnidas.includes(id));
  return (
    <div className="cuenta-interior">
      <header className="cuenta-cabeza">
        <h1>{titulo}</h1>
        {unidas.length > 0 && (
          <small>Con {unidas.map(({ numero }) => `mesa ${String(numero)}`).join(', ')}</small>
        )}
        {cuenta.porCobrarDesde !== null && <span className="chip atencion">Por cobrar</span>}
      </header>
      {hermanas.length > 1 && (
        <nav className="segmentos" aria-label="Cuentas de la mesa">
          {hermanas.map((otra, i) => (
            <button
              key={otra.id}
              type="button"
              aria-pressed={otra.id === cuenta.id}
              onClick={() => {
                alElegirCuenta(otra);
              }}
            >
              Cuenta {i + 1}
            </button>
          ))}
        </nav>
      )}
      <ul className="lineas">
        {totales.lineas.map(({ linea, importeCent, totalCent }) => (
          <li key={linea.id}>
            <button
              type="button"
              onClick={() => {
                alTocarLinea(linea);
              }}
            >
              <b>{cantidadDe(linea)}</b>
              <span>
                {linea.nombre}
                {[...linea.modificadores.map(({ nombre }) => nombre), linea.nota]
                  .filter((texto) => texto !== '')
                  .map((texto, i) => (
                    <small key={`${texto}-${String(i)}`}>{texto}</small>
                  ))}
              </span>
              <em>
                {soles(totalCent)}
                {totalCent !== importeCent && <s>{soles(importeCent)}</s>}
              </em>
            </button>
          </li>
        ))}
      </ul>
      <dl className="totales">
        {totales.descuentoCent > 0 && (
          <div>
            <dt>Descuento</dt>
            <dd>- {soles(totales.descuentoCent)}</dd>
          </div>
        )}
        {recargoCent > 0 && (
          <div>
            <dt>Recargo al consumo</dt>
            <dd>{soles(recargoCent)}</dd>
          </div>
        )}
        <div className="total">
          <dt>Total</dt>
          <dd>{soles(totales.consumoCent + recargoCent)}</dd>
        </div>
      </dl>
      <div className="cuenta-acciones">
        <Boton
          icono={Percent}
          onClick={() => {
            alActuar('descuento');
          }}
        >
          Descuento
        </Boton>
        {puede('cuenta.dividir') && (
          <Boton
            icono={Split}
            onClick={() => {
              alActuar('dividir');
            }}
          >
            Dividir
          </Boton>
        )}
        {puede('cuenta.unir') && (
          <Boton
            icono={Merge}
            onClick={() => {
              alActuar('unir');
            }}
          >
            Unir
          </Boton>
        )}
        {puede('cuenta.transferir') && cuenta.mesaId !== null && (
          <Boton
            icono={ArrowRightLeft}
            onClick={() => {
              alActuar('transferir');
            }}
          >
            Cambiar mesa
          </Boton>
        )}
        <Boton icono={ChefHat} motivo={SIN_COCINA}>
          A cocina
        </Boton>
        <Boton icono={Printer} motivo={SIN_IMPRESORA}>
          Imprimir
        </Boton>
      </div>
      <div className="cuenta-cobrar">
        {cuenta.porCobrarDesde === null && cuenta.mesaId !== null && (
          <Boton
            grande
            icono={ReceiptText}
            nombre="Marcar que pidió la cuenta"
            onClick={() => {
              void hacer((puesto) => pedirLaCuenta(puesto, persona.id, cuenta.id));
            }}
          />
        )}
        {puede('venta.cobrar') && (
          <Boton
            icono={Banknote}
            variante="principal"
            grande
            ancho
            onClick={() => {
              alActuar('cobrar');
            }}
          >
            Cobrar
          </Boton>
        )}
      </div>
    </div>
  );
}
