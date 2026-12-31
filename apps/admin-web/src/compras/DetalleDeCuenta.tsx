import { HandCoins, Wallet } from 'lucide-react';
import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { useConsulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { useConFiltros } from '../estructura/filtros';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { nombreDeOpcion } from '../insumos/tipos';
import { clases } from '../util/clases';
import { fechaCorta, soles } from '../util/formato';
import { camposDePago, leerPago, useCajasAbiertas } from './pago';
import { ESTADOS_DE_CUENTA, FORMAS_DE_PAGO, type CuentaCompleta, type Pago } from './tipos';

function RegistrarPago({
  cuenta,
  alCerrar,
  alTerminar,
}: {
  cuenta: CuentaCompleta;
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const cajas = useCajasAbiertas(String(cuenta.local_id));
  return (
    <FormularioCorto
      titulo={`Pagar a ${cuenta.proveedor}`}
      campos={(borrador) => [
        {
          clave: 'monto_cent',
          etiqueta: 'Monto',
          tipo: 'decimal',
          decimales: 2,
          unidad: 'soles',
          maximo: cuenta.saldo_cent,
          obligatorio: true,
          ayuda: `Falta pagar ${soles(cuenta.saldo_cent)}. Puedes pagar una parte.`,
        },
        ...camposDePago(borrador, cajas),
      ]}
      inicial={{ monto_cent: cuenta.saldo_cent }}
      ruta={`${RUTAS.cuentasPorPagar.ruta}/${String(cuenta.id)}/pagos`}
      cuerpoDe={({ monto_cent, ...pago }) => ({ monto_cent, ...leerPago(pago) })}
      hecho="El pago se registró."
      alCerrar={alCerrar}
      alTerminar={alTerminar}
    />
  );
}

function Pagos({ pagos, alAnular }: { pagos: readonly Pago[]; alAnular: (pago: Pago) => void }) {
  if (pagos.length === 0) return <Vacio icono={HandCoins} titulo="Todavía no hay pagos" />;
  return (
    <ul className="renglones">
      {pagos.map((pago) => (
        <li key={pago.id} className={clases(pago.anulado_en !== null && 'renglon-apagado')}>
          <span className="renglon-icono">
            <Wallet size={19} aria-hidden />
          </span>
          <span>
            {`${soles(pago.monto_cent)}, ${nombreDeOpcion(FORMAS_DE_PAGO, pago.forma) ?? 'Otro medio'}`}
            <small>
              {[
                fechaCorta(pago.pagado_en),
                pago.registrado_por,
                pago.caja === null ? null : `Salió de ${pago.caja}`,
                pago.referencia,
              ]
                .filter(Boolean)
                .join(' · ')}
            </small>
            {pago.anulado_en !== null && (
              <small>
                {`Anulado por ${pago.anulado_por ?? 'otra persona'}: ${pago.anulado_motivo ?? ''}`}
              </small>
            )}
          </span>
          {pago.anulado_en === null && (
            <Boton
              variante="tenue"
              onClick={() => {
                alAnular(pago);
              }}
            >
              Anular
            </Boton>
          )}
        </li>
      ))}
    </ul>
  );
}

function Ficha({ cuenta, recargar }: { cuenta: CuentaCompleta; recargar: () => void }) {
  const avisar = useAvisar();
  const conFiltros = useConFiltros();
  const [abierto, setAbierto] = useState<'pagar' | Pago | null>(null);
  const cerrar = () => {
    setAbierto(null);
  };
  const terminar = () => {
    cerrar();
    recargar();
  };
  return (
    <>
      <Detalle
        titulo={`Compra a ${cuenta.proveedor}`}
        estado={ESTADOS_DE_CUENTA[cuenta.estado]}
        datos={[
          { nombre: 'Monto', valor: soles(cuenta.monto_cent) },
          { nombre: 'Falta pagar', valor: soles(cuenta.saldo_cent) },
          {
            nombre: 'Vence',
            valor: cuenta.vence_en === null ? 'Sin fecha' : fechaCorta(cuenta.vence_en),
          },
          {
            nombre: 'Compra',
            valor: (
              <Link to={conFiltros(`/compras/recibidas/${String(cuenta.recepcion_id)}`)}>
                {cuenta.doc_proveedor ?? 'Ver la compra'}
              </Link>
            ),
          },
        ]}
        acciones={
          <Boton
            icono={HandCoins}
            variante="principal"
            motivo={cuenta.saldo_cent === 0 ? 'Ya está pagada' : null}
            onClick={() => {
              setAbierto('pagar');
            }}
          >
            Registrar pago
          </Boton>
        }
      />
      <Tarjeta titulo="Pagos">
        <Pagos pagos={cuenta.pagos} alAnular={setAbierto} />
      </Tarjeta>
      {abierto === 'pagar' && (
        <RegistrarPago cuenta={cuenta} alCerrar={cerrar} alTerminar={terminar} />
      )}
      {abierto !== null && typeof abierto === 'object' && (
        <ConfirmarConMotivo
          titulo={`Anular el pago de ${soles(abierto.monto_cent)}`}
          aceptar="Anular pago"
          ruta={`/v1/pagos-proveedor/${String(abierto.id)}/anulacion`}
          alCerrar={cerrar}
          alTerminar={() => {
            avisar('bien', 'El pago quedó anulado.');
            terminar();
          }}
        >
          {abierto.caja === null
            ? 'La compra vuelve a deber ese monto.'
            : `La compra vuelve a deber ese monto y el dinero regresa a ${abierto.caja}. Su turno debe seguir abierto.`}
        </ConfirmarConMotivo>
      )}
    </>
  );
}

export function DetalleDeCuenta() {
  const { id = '' } = useParams();
  const consulta = useConsulta<CuentaCompleta>('cuentasPorPagar', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="La cuenta aparecerá aquí">
      {(cuenta) => (
        <Ficha
          cuenta={cuenta}
          recargar={() => {
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </SegunConsulta>
  );
}
