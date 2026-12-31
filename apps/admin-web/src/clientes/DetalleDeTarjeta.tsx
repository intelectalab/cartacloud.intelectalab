import { ArrowDownLeft, ArrowUpRight, Ban } from 'lucide-react';
import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { useConsulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { ConfirmarConMotivo } from '../componentes/ConfirmarConMotivo';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta } from '../componentes/Estados';
import { ParaCopiar } from '../componentes/ParaCopiar';
import { Tarjeta } from '../componentes/Tarjeta';
import { fechaCorta, soles } from '../util/formato';
import { ESTADOS_DE_TARJETA, type TarjetaDeRegalo } from './tipos';

type Completa = TarjetaDeRegalo & {
  codigo: string;
  movimientos: {
    id: number;
    tipo: keyof typeof MOVIMIENTOS;
    monto_cent: number;
    verificar: boolean;
    creado_en: string;
  }[];
};

const MOVIMIENTOS = {
  carga: 'Carga',
  consumo: 'Consumo',
  vencimiento: 'Vencimiento',
  ajuste: 'Anulación',
};

function Ficha({ tarjeta, recargar }: { tarjeta: Completa; recargar: () => void }) {
  const avisar = useAvisar();
  const [anulando, setAnulando] = useState(false);
  const usada = tarjeta.movimientos.some(({ tipo }) => tipo === 'consumo');
  return (
    <>
      <Detalle
        titulo={`Tarjeta que termina en ${tarjeta.terminacion}`}
        estado={ESTADOS_DE_TARJETA[tarjeta.estado]}
        datos={[
          { nombre: 'Saldo', valor: soles(tarjeta.saldo_cent) },
          {
            nombre: 'Vence',
            valor: tarjeta.vence_en === null ? 'No vence' : fechaCorta(tarjeta.vence_en),
          },
          { nombre: 'Emitida', valor: fechaCorta(tarjeta.creada_en) },
          ...(tarjeta.cliente_id === null
            ? []
            : [
                {
                  nombre: 'Cliente',
                  valor: <Link to={`/clientes/${String(tarjeta.cliente_id)}`}>Ver su ficha</Link>,
                },
              ]),
        ]}
        acciones={
          tarjeta.estado !== 'anulada' && (
            <Boton
              icono={Ban}
              motivo={usada ? 'Ya se usó: no se puede anular' : null}
              onClick={() => {
                setAnulando(true);
              }}
            >
              Anular
            </Boton>
          )
        }
      />
      <div className="bloques">
        <Tarjeta
          titulo="Código"
          explica="Quien lo tenga puede gastar el saldo. Compártelo solo con su dueño."
        >
          <ParaCopiar nombre="Código de la tarjeta" texto={tarjeta.codigo} />
        </Tarjeta>
        <Tarjeta titulo="Movimientos">
          <ul className="renglones">
            {tarjeta.movimientos.map(({ id, tipo, monto_cent, verificar, creado_en }) => (
              <li key={id}>
                <span className="renglon-icono">
                  {monto_cent > 0 ? (
                    <ArrowDownLeft size={19} aria-hidden />
                  ) : (
                    <ArrowUpRight size={19} aria-hidden />
                  )}
                </span>
                <span>
                  {MOVIMIENTOS[tipo]}
                  <small>
                    {fechaCorta(creado_en)}
                    {verificar && ', cobrado sin conexión: revísalo'}
                  </small>
                </span>
                <span className="renglon-valor">{soles(monto_cent)}</span>
              </li>
            ))}
          </ul>
        </Tarjeta>
      </div>
      {anulando && (
        <ConfirmarConMotivo
          titulo="Anular la tarjeta"
          aceptar="Anular"
          ruta={`${RUTAS.tarjetas.ruta}/${String(tarjeta.id)}/anulacion`}
          alCerrar={() => {
            setAnulando(false);
          }}
          alTerminar={() => {
            setAnulando(false);
            avisar('bien', 'La tarjeta quedó anulada.');
            recargar();
          }}
        >
          Su saldo de {soles(tarjeta.saldo_cent)} ya no se podrá usar.
        </ConfirmarConMotivo>
      )}
    </>
  );
}

export function DetalleDeTarjeta() {
  const { id = '' } = useParams();
  const consulta = useConsulta<Completa>('tarjetas', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="Sus datos aparecerán aquí">
      {(tarjeta) => (
        <Ficha
          tarjeta={tarjeta}
          recargar={() => {
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </SegunConsulta>
  );
}
