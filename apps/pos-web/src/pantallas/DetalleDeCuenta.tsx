import {
  ArrowRightLeft,
  Banknote,
  ChefHat,
  Merge,
  Percent,
  Printer,
  ReceiptText,
  Split,
  TicketPercent,
} from 'lucide-react';
import { Boton } from '../componentes/Boton';
import { eleccionEnTexto } from '../dominio/combos';
import { Vacio } from '../componentes/Vacio';
import type { Cuenta, Linea } from '../datos/tipos';
import { valorizarCuenta, totalesConOfertas } from '../estado/calculos';
import { useAhora, useFoto, useHacer, useNodo, usePersona, useTienda } from '../estado/contexto';
import { mensajeDe } from '../mensajes';
import { ErrorDelPos } from '../datos/error-del-pos';
import { pedirLaCuenta } from '../operaciones/cuentas';
import { imprimirPrecuenta } from '../operaciones/impresion';
import { soles } from '../util/dinero';
import type { AccionDeCuenta } from './Pedido';

export const cantidadDe = ({ cantidadMil }: Linea): string => String(cantidadMil / 1000);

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
  const { hacer, ocupado } = useHacer();
  const { conexion } = useNodo();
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
  const totales = totalesConOfertas(foto, cuenta);
  const manualCent = totales.promociones.reduce(
    (resto, { descuentoCent }) => resto - descuentoCent,
    totales.descuentoCent,
  );
  const sinNodo =
    conexion === 'conectado'
      ? null
      : mensajeDe(new ErrorDelPos(conexion === 'sin_nodo' ? 'sin_nodo' : 'nodo_caido'));
  const porEnviar = cuenta.lineas.some(({ tanda }) => tanda === null);
  const sinCocina =
    sinNodo ??
    (cuenta.nodo === null
      ? mensajeDe(new ErrorDelPos('pedido_sin_nodo'))
      : porEnviar
        ? null
        : mensajeDe(new ErrorDelPos('nada_por_enviar')));
  const quienCobra = cuenta.nodo?.enCobro;
  const enOtraCaja =
    quienCobra && quienCobra.dispositivoId !== foto.equipo?.dispositivoId ? quienCobra : null;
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
        {enOtraCaja && <span className="chip atencion">Cobrando en {enOtraCaja.nombre}</span>}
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
                {[
                  ...eleccionEnTexto(linea),
                  linea.nota,
                  linea.cortesia === null ? '' : `Cortesía: ${linea.cortesia.causa}`,
                  linea.tanda === null
                    ? ''
                    : linea.enviadoCocinaEn === null
                      ? 'En cocina, sin confirmar'
                      : `En cocina, tanda ${String(linea.tanda)}`,
                ]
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
        {totales.promociones.map(({ promocionId, nombre, descuentoCent }) => (
          <div key={promocionId}>
            <dt>{nombre}</dt>
            <dd>- {soles(descuentoCent)}</dd>
          </div>
        ))}
        {manualCent > 0 && (
          <div>
            <dt>Descuento</dt>
            <dd>- {soles(manualCent)}</dd>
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
        {foto.carta.cupon.length > 0 && (
          <Boton
            icono={TicketPercent}
            onClick={() => {
              alActuar('cupon');
            }}
          >
            Cupón
          </Boton>
        )}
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
        {puede('comanda.enviar') && (
          <Boton
            icono={ChefHat}
            variante={sinCocina === null ? 'principal' : 'secundario'}
            motivo={sinCocina}
            onClick={() => {
              alActuar('cocina');
            }}
          >
            A cocina
          </Boton>
        )}
        {puede('precuenta.imprimir') && (
          <Boton
            icono={Printer}
            motivo={sinNodo ?? (ocupado ? 'Imprimiendo' : null)}
            onClick={() => {
              const mozo = foto.carta.usuario.find(({ id }) => id === cuenta.abiertaPor);
              void hacer((puesto) =>
                imprimirPrecuenta(puesto, persona.id, {
                  cuenta,
                  totales,
                  nombre: titulo,
                  atendio: mozo?.nombre ?? persona.nombre,
                  recargoCent,
                }),
              );
            }}
          >
            Precuenta
          </Boton>
        )}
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
            motivo={foto.equipo?.cajaId === null ? 'La cuenta se cobra en la caja' : null}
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
