import { Gift, HandCoins, ShoppingBag, UsersRound, X } from 'lucide-react';
import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Campo } from '../componentes/Campo';
import { Cantidad } from '../componentes/Cantidad';
import { Hoja } from '../componentes/Hoja';
import { Monto } from '../componentes/Monto';
import { Segmentos } from '../componentes/Segmentos';
import { Vacio } from '../componentes/Vacio';
import type { Cuenta, FormaDePago, TipoDeComprobante } from '../datos/tipos';
import { FORMAS_DE_COBRO } from '../dominio/caja';
import { partesIguales } from '../dominio/cuenta-por-cobrar';
import { problemaDelCliente } from '../dominio/documentos';
import {
  faltaCent,
  PAGO_VACIO,
  quitarPago,
  sumarPago,
  sumarPropina,
  vueltoCent,
  type PagoEnCurso,
} from '../dominio/pago-en-curso';
import { valorizarCuenta } from '../estado/calculos';
import { useAhora, useFoto, useHacer, usePersona, useTienda } from '../estado/contexto';
import { cobrar, type CobroHecho, type ParteDelCobro } from '../operaciones/cobro';
import { aCentimos, soles } from '../util/dinero';
import { FORMAS } from './formas';
import { PagarConTarjeta } from './PagarConTarjeta';

const BILLETES = [1000, 2000, 5000, 10_000, 20_000];
const COMPROBANTES = [
  { valor: '03', nombre: 'Boleta' },
  { valor: '01', nombre: 'Factura' },
] as const;

interface ParteEnCurso {
  tipo: TipoDeComprobante;
  documento: string;
  nombre: string;
  pago: PagoEnCurso;
}
const PARTE_NUEVA: ParteEnCurso = { tipo: '03', documento: '', nombre: '', pago: PAGO_VACIO };

const clienteDe = ({ tipo, documento, nombre }: ParteEnCurso) =>
  documento.trim() === '' && (tipo === '03' || nombre.trim() === '')
    ? null
    : {
        tipoDoc: tipo === '01' || documento.trim().length === 11 ? ('6' as const) : ('1' as const),
        numDoc: documento.trim(),
        nombre: nombre.trim(),
      };

export function Cobro({
  cuenta,
  titulo,
  alCobrar,
  alCerrar,
}: {
  cuenta: Cuenta;
  titulo: string;
  alCobrar: (cobro: CobroHecho) => void;
  alCerrar: () => void;
}) {
  const foto = useFoto();
  const persona = usePersona();
  const ahora = useAhora();
  const { parametros } = useTienda().puesto;
  const { hacer, ocupado } = useHacer();
  const [bolsas, setBolsas] = useState(
    cuenta.canal === 'para_llevar' && cuenta.lineas.some(({ aplicaIcbper }) => aplicaIcbper)
      ? 1
      : 0,
  );
  const [partes, setPartes] = useState<ParteEnCurso[]>([PARTE_NUEVA]);
  const [actual, setActual] = useState(0);
  const [texto, setTexto] = useState('');
  const [enPropina, setEnPropina] = useState(false);
  const [conTarjeta, setConTarjeta] = useState(false);

  const valorizada = valorizarCuenta(foto, cuenta, bolsas, ahora, parametros);
  const parte = partes[actual];
  if (valorizada === null || parte === undefined) {
    return (
      <Hoja titulo={`Cobrar ${titulo.toLowerCase()}`} alCerrar={alCerrar}>
        <Vacio icono={HandCoins} titulo="Falta el impuesto de hoy">
          Conecta este equipo a internet para descargarlo. La cuenta sigue guardada.
        </Vacio>
      </Hoja>
    );
  }
  if (cuenta.lineas.every(({ cortesia }) => cortesia !== null)) {
    return (
      <Hoja
        titulo={`Cerrar ${titulo.toLowerCase()}`}
        alCerrar={alCerrar}
        pie={
          <Boton
            variante="principal"
            grande
            ancho
            motivo={ocupado ? 'Guardando' : null}
            onClick={() => {
              void hacer((puesto) =>
                cobrar(puesto, persona.id, { cuentaId: cuenta.id, bolsas: 0, partes: [] }),
              ).then((hecho) => {
                if (hecho) alCobrar(hecho);
              });
            }}
          >
            Cerrar sin cobro
          </Boton>
        }
      >
        <Vacio icono={Gift} titulo="Todo es cortesía">
          No se cobra ni se emite comprobante. Queda en el historial con su motivo.
        </Vacio>
      </Hoja>
    );
  }
  const importes = partesIguales(valorizada.totalCent, partes.length);
  const importeCent = importes[actual] ?? 0;
  const falta = faltaCent(importeCent, parte.pago);
  const vuelto = vueltoCent(parte.pago);
  const escrito = texto === '' ? null : aCentimos(texto);
  const yaPago = partes.some(({ pago }) => pago.pagos.length > 0);

  const cambiar = (cambios: Partial<ParteEnCurso>) => {
    setPartes(partes.map((otra, i) => (i === actual ? { ...otra, ...cambios } : otra)));
  };
  const pagarCon = (forma: FormaDePago, montoCent: number) => {
    if (montoCent <= 0) return;
    cambiar({
      pago: enPropina
        ? sumarPropina(parte.pago, forma, montoCent)
        : sumarPago(parte.pago, importeCent, forma, montoCent),
    });
    setTexto('');
    setEnPropina(false);
  };
  const problemaDe = (una: ParteEnCurso, i: number): string | null => {
    const importe = importes[i] ?? 0;
    if (faltaCent(importe, una.pago) > 0) {
      return `Falta pagar ${soles(faltaCent(importe, una.pago))}`;
    }
    const exige =
      parametros.boletaExigeDocumentoDesdeCent !== null &&
      importe >= parametros.boletaExigeDocumentoDesdeCent;
    const problema = problemaDelCliente(una.tipo, clienteDe(una), exige);
    if (problema === null) return null;
    return problema === 'documento_invalido'
      ? 'Revisa el número de documento'
      : una.tipo === '01'
        ? 'Escribe el RUC y la razón social'
        : 'Escribe el documento del cliente';
  };
  const pendiente = partes.findIndex((una, i) => i !== actual && problemaDe(una, i) !== null);
  const motivo = ocupado ? 'Guardando el cobro' : problemaDe(parte, actual);

  const terminar = () => {
    if (pendiente >= 0) {
      setActual(pendiente);
      setTexto('');
      return;
    }
    const listas: ParteDelCobro[] = partes.map((una) => ({
      tipo: una.tipo,
      cliente: clienteDe(una),
      pagos: una.pago.pagos,
      recibidoCent: una.pago.pagos.some(({ forma }) => forma === 'efectivo')
        ? una.pago.entregadoCent
        : null,
    }));
    void hacer((puesto) =>
      cobrar(puesto, persona.id, { cuentaId: cuenta.id, bolsas, partes: listas }),
    ).then((hecho) => {
      if (hecho) alCobrar(hecho);
    });
  };

  if (conTarjeta) {
    return (
      <PagarConTarjeta
        faltaCent={escrito ? Math.min(escrito, falta) : falta}
        usadoCent={(codigo) =>
          partes
            .flatMap(({ pago }) => pago.pagos)
            .filter(({ tarjeta }) => tarjeta?.codigo === codigo)
            .reduce((suma, { montoCent }) => suma + montoCent, 0)
        }
        alPagar={({ codigo, sinRed }, montoCent) => {
          cambiar({
            pago: sumarPago(parte.pago, importeCent, 'tarjeta_regalo', montoCent, {
              codigo,
              sinRed,
            }),
          });
          setTexto('');
          setConTarjeta(false);
        }}
        alCerrar={() => {
          setConTarjeta(false);
        }}
      />
    );
  }

  return (
    <Hoja titulo={`Cobrar ${titulo.toLowerCase()}`} ancha alCerrar={alCerrar}>
      <div className="cobro">
        <section className="cobro-resumen">
          <div className="cobro-falta" role="status">
            <span>{falta > 0 ? 'Falta pagar' : vuelto > 0 ? 'Vuelto' : 'Pagado'}</span>
            <strong key={`${String(falta)}-${String(vuelto)}`}>
              {soles(falta > 0 ? falta : vuelto > 0 ? vuelto : importeCent)}
            </strong>
            {(falta !== importeCent || partes.length > 1) && (
              <small>
                {partes.length > 1
                  ? `Parte ${String(actual + 1)} de ${String(partes.length)}, de ${soles(valorizada.totalCent)}`
                  : `de ${soles(importeCent)}`}
              </small>
            )}
          </div>
          {partes.length > 1 && (
            <Segmentos
              nombre="Partes"
              opciones={partes.map((_, i) => ({ valor: i, nombre: String(i + 1) }))}
              valor={actual}
              alElegir={(i) => {
                setActual(i);
                setTexto('');
              }}
            />
          )}
          <ul className="pagos">
            {parte.pago.pagos.map((pago) => {
              const { nombre, icono: Icono } = FORMAS[pago.forma];
              return (
                <li key={`${pago.forma}-${String(pago.esPropina)}-${pago.tarjeta?.codigo ?? ''}`}>
                  <Icono size={18} aria-hidden />
                  <span>{pago.esPropina ? `Propina, ${nombre.toLowerCase()}` : nombre}</span>
                  <em>{soles(pago.montoCent)}</em>
                  <Boton
                    icono={X}
                    nombre={`Quitar ${nombre}`}
                    variante="tenue"
                    onClick={() => {
                      cambiar({ pago: quitarPago(parte.pago, pago) });
                    }}
                  />
                </li>
              );
            })}
          </ul>
          <div className="formulario">
            <Segmentos
              nombre="Comprobante"
              opciones={COMPROBANTES}
              valor={parte.tipo}
              alElegir={(tipo) => {
                cambiar({ tipo });
              }}
            />
            <div className="fila fila-campos">
              <Campo
                nombre={parte.tipo === '01' ? 'RUC' : 'DNI o RUC (opcional)'}
                teclado="numeric"
                largo={11}
                valor={parte.documento}
                alCambiar={(documento) => {
                  cambiar({ documento });
                }}
              />
              {(parte.tipo === '01' || parte.documento !== '') && (
                <Campo
                  nombre={parte.tipo === '01' ? 'Razón social' : 'Nombre (opcional)'}
                  valor={parte.nombre}
                  alCambiar={(nombre) => {
                    cambiar({ nombre });
                  }}
                />
              )}
            </div>
            {!yaPago && (
              <>
                <div className="ajuste">
                  <UsersRound size={19} aria-hidden />
                  <span>Partes iguales</span>
                  <Cantidad
                    nombre="partes"
                    valor={partes.length}
                    minimo={1}
                    maximo={bolsas > 0 ? 1 : 20}
                    alCambiar={(cantidad) => {
                      setActual(0);
                      setPartes(
                        Array.from({ length: cantidad }, (_, i) => partes[i] ?? PARTE_NUEVA),
                      );
                    }}
                  />
                </div>
                {cuenta.canal === 'para_llevar' && partes.length === 1 && (
                  <div className="ajuste">
                    <ShoppingBag size={19} aria-hidden />
                    <span>Bolsas</span>
                    <Cantidad nombre="bolsas" valor={bolsas} maximo={50} alCambiar={setBolsas} />
                  </div>
                )}
              </>
            )}
          </div>
        </section>
        <section className="cobro-medios">
          <Segmentos
            nombre="Qué estás cobrando"
            opciones={[
              { valor: 'cuenta', nombre: 'Cuenta' },
              { valor: 'propina', nombre: 'Propina' },
            ]}
            valor={enPropina ? 'propina' : 'cuenta'}
            alElegir={(cual) => {
              setEnPropina(cual === 'propina');
              setTexto('');
            }}
          />
          <Monto nombre="Monto recibido" texto={texto} alCambiar={setTexto} />
          {!enPropina && falta > 0 && (
            <div className="billetes">
              {BILLETES.filter((billete) => billete > falta).map((billete) => (
                <button
                  key={billete}
                  type="button"
                  onClick={() => {
                    pagarCon('efectivo', billete);
                  }}
                >
                  {soles(billete).replace('.00', '')}
                </button>
              ))}
            </div>
          )}
          <div className="medios">
            {FORMAS_DE_COBRO.map((forma) => (
              <Boton
                key={forma}
                icono={FORMAS[forma].icono}
                grande
                motivo={
                  enPropina
                    ? escrito
                      ? null
                      : 'Escribe la propina'
                    : falta === 0
                      ? 'La cuenta ya está pagada'
                      : null
                }
                onClick={() => {
                  pagarCon(forma, escrito ?? falta);
                }}
              >
                {FORMAS[forma].nombre}
              </Boton>
            ))}
            <Boton
              icono={FORMAS.tarjeta_regalo.icono}
              grande
              motivo={
                enPropina
                  ? 'La propina no se paga con tarjeta de regalo'
                  : falta === 0
                    ? 'La cuenta ya está pagada'
                    : null
              }
              onClick={() => {
                setConTarjeta(true);
              }}
            >
              Regalo
            </Boton>
          </div>
          <Boton variante="principal" grande ancho motivo={motivo} onClick={terminar}>
            {pendiente >= 0 && motivo === null ? 'Siguiente parte' : 'Terminar cobro'}
          </Boton>
        </section>
      </div>
    </Hoja>
  );
}
