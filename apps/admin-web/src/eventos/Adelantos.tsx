import { Ban, HandCoins, Plus } from 'lucide-react';
import { useState } from 'react';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { Vacio } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import type { DefinicionDeCampo } from '../formulario/campos';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { fechaCorta, soles } from '../util/formato';
import { FORMAS, type Adelanto, type Cotizacion } from './tipos';

const CAMPOS: DefinicionDeCampo[] = [
  {
    clave: 'monto_cent',
    etiqueta: 'Importe',
    tipo: 'decimal',
    decimales: 2,
    unidad: 'soles',
    obligatorio: true,
    mitad: true,
  },
  {
    clave: 'forma',
    etiqueta: 'Cómo pagó',
    tipo: 'lista',
    opciones: FORMAS,
    obligatorio: true,
    mitad: true,
  },
  {
    clave: 'comprobante',
    etiqueta: 'Comprobante',
    tipo: 'texto',
    maximo: 13,
    patron: {
      regla: /^[A-Z0-9]{4}-\d{1,8}$/,
      mensaje: 'Escribe la serie y el número, como B001-125.',
    },
    ayuda: 'El número de la boleta o factura que entregaste por este adelanto.',
  },
];

export function Adelantos({
  cotizacion,
  recargar,
}: {
  cotizacion: Cotizacion;
  recargar: () => void;
}) {
  const avisar = useAvisar();
  const [abierto, setAbierto] = useState<Adelanto | 'nuevo' | null>(null);
  const base = `${RUTAS.cotizaciones.ruta}/${String(cotizacion.id)}/adelantos`;
  const confirmada = cotizacion.estado === 'confirmada';
  const cerrar = () => {
    setAbierto(null);
  };
  const terminar = () => {
    cerrar();
    recargar();
  };
  return (
    <Tarjeta
      titulo="Adelantos"
      explica="El primer adelanto separa el ambiente y la fecha."
      accion={
        <Boton
          icono={Plus}
          motivo={
            !confirmada
              ? 'Primero confirma el evento'
              : cotizacion.saldo_cent <= 0
                ? 'Ya está todo pagado'
                : null
          }
          onClick={() => {
            setAbierto('nuevo');
          }}
        >
          Registrar adelanto
        </Boton>
      }
    >
      {cotizacion.adelantos.length === 0 ? (
        <Vacio icono={HandCoins} titulo="Sin adelantos" />
      ) : (
        <>
          <ul className="renglones">
            {cotizacion.adelantos.map((adelanto) => (
              <li key={adelanto.id} className={adelanto.anulado ? 'renglon-apagado' : undefined}>
                <span className="renglon-icono">
                  <HandCoins size={19} aria-hidden />
                </span>
                <span className="recortado">
                  {FORMAS.find(({ valor }) => valor === adelanto.forma)?.nombre}
                  {adelanto.anulado && ', anulado'}
                  <small>
                    {[fechaCorta(adelanto.registrado_en), adelanto.comprobante]
                      .filter((dato) => dato !== null)
                      .join(', ')}
                  </small>
                </span>
                <span className="renglon-valor">{soles(adelanto.monto_cent)}</span>
                {confirmada && !adelanto.anulado && (
                  <Boton
                    icono={Ban}
                    nombre={`Anular el adelanto de ${soles(adelanto.monto_cent)}`}
                    variante="tenue"
                    onClick={() => {
                      setAbierto(adelanto);
                    }}
                  />
                )}
              </li>
            ))}
          </ul>
          <p className="cifra-suelta cifra-al-pie">
            Falta pagar <strong>{soles(cotizacion.saldo_cent)}</strong>
          </p>
        </>
      )}
      {abierto === 'nuevo' && (
        <FormularioCorto
          titulo="Registrar adelanto"
          campos={CAMPOS}
          ruta={base}
          hecho="El adelanto quedó registrado."
          alCerrar={cerrar}
          alTerminar={terminar}
        />
      )}
      {abierto !== null && abierto !== 'nuevo' && (
        <ConfirmarConMotivo
          titulo="Anular el adelanto"
          aceptar="Anular"
          ruta={`${base}/${String(abierto.id)}/anulacion`}
          alCerrar={cerrar}
          alTerminar={() => {
            avisar('bien', 'El adelanto quedó anulado.');
            terminar();
          }}
        >
          Se descuenta {soles(abierto.monto_cent)} de lo pagado. Si era el único, el ambiente y la
          fecha quedan libres.
        </ConfirmarConMotivo>
      )}
    </Tarjeta>
  );
}
