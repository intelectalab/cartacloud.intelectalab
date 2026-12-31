import {
  ArrowLeft,
  CircleCheck,
  CloudUpload,
  ReceiptText,
  RotateCcw,
  ShieldCheck,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Campo } from '../componentes/Campo';
import { Segmentos } from '../componentes/Segmentos';
import type { Autorizacion, DiferenciaPorForma } from '../datos/tipos';
import { FORMAS_DEL_ARQUEO, type MontosPorForma } from '../dominio/caja';
import { totalesDe } from '../dominio/totales';
import { nombreDeCuenta } from '../estado/calculos';
import { useFoto, useHacer, usePersona, useSincronizacion, useTienda } from '../estado/contexto';
import { declararArqueo } from '../operaciones/turno';
import { clases } from '../util/clases';
import { aCentimos, soles } from '../util/dinero';
import { Autorizar } from './Autorizar';
import { FORMAS } from './formas';

const DENOMINACIONES = [20_000, 10_000, 5000, 2000, 1000, 500, 200, 100, 50, 20, 10];
const OTRAS_FORMAS = FORMAS_DEL_ARQUEO.filter((forma) => forma !== 'efectivo');
type Resultado = { cerrado: boolean; detalle: DiferenciaPorForma[]; continuado: boolean };

export function Cierre({ alTerminar }: { alTerminar: () => void }) {
  const foto = useFoto();
  const persona = usePersona();
  const { motor } = useTienda();
  const { enLinea, trabajando } = useSincronizacion();
  const { hacer, ocupado } = useHacer();
  const [comoCuenta, setComoCuenta] = useState<'billetes' | 'total'>('billetes');
  const [billetes, setBilletes] = useState<Record<number, string>>({});
  const [montos, setMontos] = useState<Record<string, string>>({});
  const [resultado, setResultado] = useState<Resultado | null>(null);
  const [contando, setContando] = useState(true);
  const [porAutorizar, setPorAutorizar] = useState<MontosPorForma | null>(null);
  useEffect(() => {
    void motor.sincronizar();
  }, [motor]);

  const conteoCent = DENOMINACIONES.reduce(
    (suma, valor) => suma + valor * Number(billetes[valor] ?? 0),
    0,
  );
  const hayConteo = Object.values(billetes).some((cantidad) => cantidad !== '');
  const declarado: MontosPorForma = {};
  const efectivo =
    comoCuenta === 'billetes'
      ? hayConteo
        ? conteoCent
        : null
      : aCentimos(montos['efectivo'] ?? '');
  if (efectivo !== null) declarado.efectivo = efectivo;
  for (const forma of OTRAS_FORMAS) {
    const monto = aCentimos(montos[forma] ?? '');
    if (monto !== null) declarado[forma] = monto;
  }
  const falta = FORMAS_DEL_ARQUEO.find((forma) => declarado[forma] === undefined);
  const yaDeclaro = (foto.turno?.declaraciones.length ?? 0) > 0;

  const declarar = async (cuanto: MontosPorForma, autorizacion?: Autorizacion) => {
    const continuado = foto.turno?.continuado ?? false;
    const cierre = await hacer((puesto) =>
      declararArqueo(puesto, persona.id, {
        declarado: cuanto,
        hayRed: motor.estado.enLinea,
        autorizacion,
      }),
    );
    setPorAutorizar(null);
    if (cierre?.detalle) {
      setResultado({
        cerrado: cierre.turno.estado !== 'abierto',
        detalle: cierre.detalle,
        continuado,
      });
      setContando(false);
    }
  };

  if (resultado !== null && !contando) {
    return (
      <section className="cierre">
        {resultado.cerrado && <CircleCheck className="cierre-listo" size={52} aria-hidden />}
        <h1>{resultado.cerrado ? 'Turno cerrado' : 'El faltante pasa el tope'}</h1>
        <p className="tenue">
          {resultado.cerrado
            ? enLinea
              ? 'El cierre se está subiendo.'
              : 'El cierre queda guardado y sube después de las ventas, cuando vuelva el internet.'
            : 'Tu conteo quedó guardado. Vuelve a contar o pide que lo autoricen.'}
          {resultado.continuado &&
            ' El turno empezó en otro equipo: la diferencia final se calcula al subirlo.'}
        </p>
        <table className="arqueo">
          <thead>
            <tr>
              <th>Forma de pago</th>
              <th>Contado</th>
              <th>Esperado</th>
              <th>Diferencia</th>
            </tr>
          </thead>
          <tbody>
            {resultado.detalle
              .filter(({ esperadoCent, declaradoCent }) => esperadoCent + declaradoCent > 0)
              .map(({ formaPago, esperadoCent, declaradoCent }) => {
                const diferencia = declaradoCent - esperadoCent;
                return (
                  <tr key={formaPago}>
                    <th scope="row">{FORMAS[formaPago].nombre}</th>
                    <td>{soles(declaradoCent)}</td>
                    <td>{soles(esperadoCent)}</td>
                    <td className={clases(diferencia < 0 && 'mal', diferencia > 0 && 'atencion')}>
                      {diferencia === 0
                        ? 'Cuadra'
                        : `${diferencia < 0 ? 'Falta' : 'Sobra'} ${soles(Math.abs(diferencia))}`}
                    </td>
                  </tr>
                );
              })}
          </tbody>
        </table>
        {resultado.cerrado ? (
          <Boton variante="principal" grande onClick={alTerminar}>
            Listo
          </Boton>
        ) : (
          <div className="fila">
            <Boton
              icono={RotateCcw}
              grande
              onClick={() => {
                setContando(true);
              }}
            >
              Contar otra vez
            </Boton>
            <Boton
              icono={ShieldCheck}
              variante="principal"
              grande
              onClick={() => {
                setPorAutorizar(declarado);
              }}
            >
              Autorizar y cerrar
            </Boton>
          </div>
        )}
        {porAutorizar && foto.turno && (
          <Autorizar
            titulo="Cerrar con faltante"
            capacidad="turno.cerrar_con_faltante"
            objetoTipo="turno_caja"
            objetoId={foto.turno.id}
            alAutorizar={(autorizacion) => {
              void declarar(porAutorizar, autorizacion);
            }}
            alCerrar={() => {
              setPorAutorizar(null);
            }}
          />
        )}
      </section>
    );
  }

  const volver = (
    <Boton icono={ArrowLeft} variante="tenue" onClick={alTerminar}>
      Volver a vender
    </Boton>
  );
  const colaImpide = enLinea && foto.cola.length > 0;
  if (foto.cuentas.length > 0 || colaImpide) {
    return (
      <section className="cierre">
        {volver}
        <h1>Antes de cerrar</h1>
        {foto.cuentas.length > 0 && (
          <>
            <p className="tenue">Cobra estas cuentas o quita sus platos.</p>
            <ul className="impedimentos">
              {foto.cuentas.map((cuenta) => (
                <li key={cuenta.id}>
                  <ReceiptText size={19} aria-hidden />
                  <span>{nombreDeCuenta(foto, cuenta)}</span>
                  <em>{soles(totalesDe(cuenta).consumoCent)}</em>
                </li>
              ))}
            </ul>
          </>
        )}
        {colaImpide && (
          <ul className="impedimentos">
            <li>
              <CloudUpload size={19} aria-hidden />
              <span>
                {foto.cola.length === 1
                  ? 'Falta subir 1 registro'
                  : `Faltan subir ${String(foto.cola.length)} registros`}
              </span>
              <Boton
                motivo={trabajando ? 'Ya se están subiendo' : null}
                onClick={() => {
                  void motor.sincronizar();
                }}
              >
                Subir ahora
              </Boton>
            </li>
          </ul>
        )}
      </section>
    );
  }

  return (
    <section className="cierre">
      {volver}
      <h1>Cuenta lo que hay en la caja</h1>
      <p className="tenue">Después de declarar verás si cuadra.</p>
      <div className="conteo">
        <fieldset className="grupo">
          <legend>Efectivo</legend>
          <Segmentos
            nombre="Cómo cuentas el efectivo"
            opciones={[
              { valor: 'billetes', nombre: 'Por billetes' },
              { valor: 'total', nombre: 'Solo el total' },
            ]}
            valor={comoCuenta}
            alElegir={setComoCuenta}
          />
          {comoCuenta === 'billetes' ? (
            <>
              <div className="denominaciones">
                {DENOMINACIONES.map((valor) => (
                  <Campo
                    key={valor}
                    nombre={soles(valor)}
                    teclado="numeric"
                    largo={4}
                    ejemplo="0"
                    valor={billetes[valor] ?? ''}
                    alCambiar={(cantidad) => {
                      if (/^\d*$/.test(cantidad)) setBilletes({ ...billetes, [valor]: cantidad });
                    }}
                  />
                ))}
              </div>
              <p className="conteo-total">
                Suma <strong>{soles(conteoCent)}</strong>
              </p>
            </>
          ) : (
            <Campo
              nombre="Total en efectivo"
              teclado="decimal"
              ejemplo="0.00"
              valor={montos['efectivo'] ?? ''}
              alCambiar={(valor) => {
                setMontos({ ...montos, efectivo: valor });
              }}
            />
          )}
        </fieldset>
        <fieldset className="grupo">
          <legend>
            Otras formas <small>Escribe 0 si no hubo</small>
          </legend>
          {OTRAS_FORMAS.map((forma) => (
            <Campo
              key={forma}
              nombre={FORMAS[forma].nombre}
              teclado="decimal"
              ejemplo="0.00"
              valor={montos[forma] ?? ''}
              alCambiar={(valor) => {
                setMontos({ ...montos, [forma]: valor });
              }}
            />
          ))}
        </fieldset>
      </div>
      <Boton
        variante="principal"
        grande
        motivo={
          ocupado
            ? 'Cerrando'
            : falta
              ? `Falta contar: ${FORMAS[falta].nombre.toLowerCase()}`
              : null
        }
        onClick={() => {
          if (yaDeclaro) setPorAutorizar(declarado);
          else void declarar(declarado);
        }}
      >
        {yaDeclaro ? 'Autorizar y cerrar' : 'Declarar y cerrar'}
      </Boton>
      {porAutorizar && foto.turno && (
        <Autorizar
          titulo="Segundo conteo"
          capacidad="turno.cerrar_con_faltante"
          objetoTipo="turno_caja"
          objetoId={foto.turno.id}
          alAutorizar={(autorizacion) => {
            void declarar(porAutorizar, autorizacion);
          }}
          alCerrar={() => {
            setPorAutorizar(null);
          }}
        />
      )}
    </section>
  );
}
