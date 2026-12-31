import { Ban, Printer, ReceiptText, Search } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { useAvisar } from '../componentes/avisar';
import { Boton } from '../componentes/Boton';
import { Campo } from '../componentes/Campo';
import { Hoja } from '../componentes/Hoja';
import { Vacio } from '../componentes/Vacio';
import { nombreDeCuenta } from '../estado/calculos';
import { useFoto, useHacer, useLugar, useNodo, usePersona, useTienda } from '../estado/contexto';
import type { VentaCobrada } from '../estado/tienda';
import { anularVenta, efectivoDe } from '../operaciones/anulacion';
import { imprimirComprobantes } from '../operaciones/impresion';
import { soles } from '../util/dinero';
import { contieneTexto } from '../util/texto';
import { horaCorta } from '../util/tiempo';
import { Autorizar } from './Autorizar';
import { cantidadDe } from './DetalleDeCuenta';
import { FORMAS, numeroDelComprobante } from './formas';

const CUANTAS = 60;

function Anular({
  venta,
  alTerminar,
  alCerrar,
}: {
  venta: VentaCobrada;
  alTerminar: () => void;
  alCerrar: () => void;
}) {
  const persona = usePersona();
  const avisar = useAvisar();
  const { hacer, ocupado } = useHacer();
  const [motivo, setMotivo] = useState('');
  const [autorizando, setAutorizando] = useState(false);
  const efectivoCent = efectivoDe(venta.cuenta);
  if (autorizando) {
    return (
      <Autorizar
        titulo="Autorizar la anulación"
        capacidad="comprobante.anular"
        objetoTipo="venta"
        objetoId={venta.cuenta.id}
        alAutorizar={(autorizacion) => {
          void hacer((puesto) =>
            anularVenta(puesto, persona.id, { cuentaId: venta.cuenta.id, motivo, autorizacion }),
          ).then((hecha) => {
            if (!hecha) {
              setAutorizando(false);
              return;
            }
            avisar(
              'bien',
              efectivoCent > 0
                ? `Venta anulada. Devuelve ${soles(efectivoCent)} en efectivo.`
                : 'Venta anulada.',
            );
            alTerminar();
          });
        }}
        alCerrar={() => {
          setAutorizando(false);
        }}
      />
    );
  }
  return (
    <Hoja
      titulo="Anular la venta"
      alCerrar={alCerrar}
      pie={
        <Boton
          variante="peligro"
          grande
          ancho
          motivo={ocupado ? 'Guardando' : motivo.trim() === '' ? 'Escribe el motivo' : null}
          onClick={() => {
            setAutorizando(true);
          }}
        >
          Anular {soles(venta.cuenta.totalCent ?? 0)}
        </Boton>
      }
    >
      <div className="formulario">
        <Campo
          nombre="Motivo"
          valor={motivo}
          alCambiar={setMotivo}
          ejemplo="Se cobró a otra mesa"
          largo={200}
          enfocar
        />
        <p className="tenue">
          {efectivoCent > 0
            ? `Devuelve ${soles(efectivoCent)} en efectivo. El número del comprobante no se vuelve a usar.`
            : 'El número del comprobante no se vuelve a usar.'}
        </p>
      </div>
    </Hoja>
  );
}

export function VentasCobradas({ alCerrar }: { alCerrar: () => void }) {
  const foto = useFoto();
  const tienda = useTienda();
  const { empresa } = useLugar();
  const persona = usePersona();
  const { conexion } = useNodo();
  const { hacer, ocupado } = useHacer();
  const [ventas, setVentas] = useState<VentaCobrada[] | null>(null);
  const [buscado, setBuscado] = useState('');
  const [elegidaId, setElegidaId] = useState<string | null>(null);
  const [anulando, setAnulando] = useState(false);
  const cargar = useCallback(() => {
    void tienda.ventasCobradas().then(setVentas);
  }, [tienda]);
  useEffect(cargar, [cargar]);

  const elegida = ventas?.find(({ cuenta }) => cuenta.id === elegidaId);
  const numerosDe = ({ comprobantes }: VentaCobrada) =>
    comprobantes.map(({ serie, correlativo }) => numeroDelComprobante(serie, correlativo));
  const volver = () => {
    setElegidaId(null);
    setAnulando(false);
  };

  if (elegida && anulando) {
    return (
      <Anular
        venta={elegida}
        alTerminar={() => {
          cargar();
          volver();
        }}
        alCerrar={() => {
          setAnulando(false);
        }}
      />
    );
  }
  if (elegida) {
    const { cuenta } = elegida;
    return (
      <Hoja
        titulo={nombreDeCuenta(foto, cuenta)}
        alCerrar={volver}
        pie={
          cuenta.estado === 'cobrada' && (
            <Boton
              icono={Ban}
              grande
              ancho
              motivo={foto.turno === null ? 'Abre el turno para anular una venta' : null}
              onClick={() => {
                setAnulando(true);
              }}
            >
              Anular venta
            </Boton>
          )
        }
      >
        <p className="tenue">{numerosDe(elegida).join(', ') || 'Cortesía, sin comprobante'}</p>
        {cuenta.anulacion !== null && (
          <p className="problema">Anulada. {cuenta.anulacion.motivo}</p>
        )}
        {elegida.comprobantes.length > 0 && conexion === 'conectado' && (
          <Boton
            icono={Printer}
            motivo={ocupado ? 'Imprimiendo' : null}
            onClick={() => {
              void hacer((puesto) =>
                imprimirComprobantes(puesto, persona.id, {
                  cuenta,
                  comprobantes: elegida.comprobantes,
                  formas: (forma) => FORMAS[forma].nombre,
                  otraVez: true,
                }),
              );
            }}
          >
            Imprimir otra vez
          </Boton>
        )}
        <ul className="lista-simple">
          {cuenta.lineas.map((linea) => (
            <li key={linea.id}>
              <b>{cantidadDe(linea)}</b>
              <span>
                {linea.nombre}
                {linea.cortesia !== null && <small>Cortesía: {linea.cortesia.causa}</small>}
              </span>
            </li>
          ))}
        </ul>
        <ul className="lista-simple">
          {cuenta.pagos.map(({ id, forma, montoCent, esPropina }) => (
            <li key={id}>
              <span>
                {FORMAS[forma].nombre}
                {esPropina && <small>Propina</small>}
              </span>
              <em>{soles(montoCent)}</em>
            </li>
          ))}
          <li>
            <span>Total</span>
            <em>{soles(cuenta.totalCent ?? 0)}</em>
          </li>
        </ul>
      </Hoja>
    );
  }
  const visibles = (ventas ?? []).filter((venta) =>
    contieneTexto([nombreDeCuenta(foto, venta.cuenta), ...numerosDe(venta)].join(' '), buscado),
  );
  return (
    <Hoja titulo="Ventas cobradas" alCerrar={alCerrar}>
      <label className="buscador">
        <Search size={18} aria-hidden />
        <input
          type="search"
          aria-label="Buscar venta"
          placeholder="Mesa, pedido o comprobante"
          value={buscado}
          onChange={(evento) => {
            setBuscado(evento.target.value);
          }}
        />
      </label>
      {ventas !== null && visibles.length === 0 && (
        <Vacio
          icono={ReceiptText}
          titulo={buscado.trim() === '' ? 'Aún no hay ventas en este equipo' : 'No la encontramos'}
        />
      )}
      <ul className="fichas">
        {visibles.slice(0, CUANTAS).map((venta) => (
          <li key={venta.cuenta.id}>
            <button
              type="button"
              className="pedido-ficha"
              onClick={() => {
                setElegidaId(venta.cuenta.id);
              }}
            >
              <span>
                {nombreDeCuenta(foto, venta.cuenta)}
                <small>
                  {[
                    horaCorta(venta.cuenta.cobradaEn ?? '', empresa.zonaHoraria),
                    ...numerosDe(venta),
                  ].join(', ')}
                </small>
              </span>
              {venta.cuenta.estado === 'anulada' && <span className="chip mal">Anulada</span>}
              <em>{soles(venta.cuenta.totalCent ?? 0)}</em>
            </button>
          </li>
        ))}
      </ul>
    </Hoja>
  );
}
