import { clases } from '@panel/util/clases';
import { numero, soles } from '@panel/util/formato';
import { CalendarCheck, CalendarX, Check, CircleX } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { useParams } from 'react-router';
import { useEnvio, useLectura } from '../api';
import { Aviso, Espera } from '../piezas/Espera';
import { Hoja } from '../piezas/Hoja';
import { Marco } from '../piezas/Marco';
import { Placa } from '../piezas/Placa';
import type { Canal, EstadoDePedido, FilaSeguida, PedidoSeguido, ReservaSeguida } from '../tipos';

const CADA_MS = 15_000;

function useSeguimiento<T>(que: 'pedidos' | 'reservas' | 'fila') {
  const { seguimiento = '' } = useParams();
  const ruta = `/${que}/${seguimiento}`;
  return { ruta, ...useLectura<T>(ruta, CADA_MS) };
}

function Dejar({
  ruta,
  texto,
  pregunta,
  alTerminar,
}: {
  ruta: string;
  texto: string;
  pregunta: string;
  alTerminar: () => void;
}) {
  const [abierto, setAbierto] = useState(false);
  const { enviar, enviando, problema } = useEnvio(() => {
    setAbierto(false);
    alTerminar();
  });
  return (
    <>
      <button
        type="button"
        className="accion accion-tenue"
        onClick={() => {
          setAbierto(true);
        }}
      >
        {texto}
      </button>
      {abierto && (
        <Hoja
          titulo={pregunta}
          alCerrar={() => {
            setAbierto(false);
          }}
          pie={
            <button
              type="button"
              className="accion accion-mal"
              disabled={enviando}
              onClick={() => {
                enviar(ruta);
              }}
            >
              {texto}
            </button>
          }
        >
          <p>Esto no se puede deshacer.</p>
          <Aviso problema={problema} />
        </Hoja>
      )}
    </>
  );
}

const Mensaje = ({
  icono,
  titulo,
  children,
}: {
  icono?: ReactNode;
  titulo: string;
  children?: ReactNode;
}) => (
  <div className="mensaje" role="status">
    {icono}
    <h2>{titulo}</h2>
    {children}
  </div>
);

const PASOS: Record<Canal, EstadoDePedido[]> = {
  qr_mesa: ['por_confirmar', 'recibido', 'en_cocina', 'listo', 'entregado'],
  kiosco: ['por_confirmar', 'recibido', 'en_cocina', 'listo', 'entregado'],
  para_llevar: ['por_confirmar', 'recibido', 'en_cocina', 'listo', 'entregado'],
  delivery: ['por_confirmar', 'recibido', 'en_cocina', 'listo', 'en_camino', 'entregado'],
};

const nombreDelPaso = (paso: EstadoDePedido, canal: Canal): string =>
  ({
    por_confirmar: canal === 'kiosco' ? 'Paga en caja' : 'Esperando confirmación',
    recibido: 'Confirmado',
    en_cocina: 'En cocina',
    listo: canal === 'para_llevar' || canal === 'kiosco' ? 'Listo para recoger' : 'Listo',
    en_camino: 'En camino',
    entregado: 'Entregado',
    rechazado: 'No se pudo tomar tu pedido',
    cancelado: 'Pedido cancelado',
  })[paso];

function Avance({ pedido: { estado, canal } }: { pedido: PedidoSeguido }) {
  const pasos = PASOS[canal];
  const actual = pasos.indexOf(estado);
  return (
    <ol className="avance">
      {pasos.map((paso, i) => (
        <li
          key={paso}
          className={clases(i < actual && 'hecho', i === actual && 'actual')}
          aria-current={i === actual ? 'step' : undefined}
        >
          <i>{i < actual && <Check size={14} aria-hidden />}</i>
          {nombreDelPaso(paso, canal)}
        </li>
      ))}
    </ol>
  );
}

export function SeguirPedido() {
  const { ruta, datos, problema, volver } = useSeguimiento<PedidoSeguido>('pedidos');
  if (datos === undefined) return <Espera problema={problema} volver={volver} />;
  const caido = datos.estado === 'rechazado' || datos.estado === 'cancelado';
  return (
    <Marco lugar={datos} placa={<Placa rotulo="Pedido" valor={datos.codigo} />}>
      <main className="cuerpo formulario">
        {caido ? (
          <Mensaje
            icono={<CircleX size={32} aria-hidden />}
            titulo={nombreDelPaso(datos.estado, datos.canal)}
          >
            {datos.motivo !== null && <p>{datos.motivo}</p>}
          </Mensaje>
        ) : (
          <Avance pedido={datos} />
        )}
        <ul className="lineas">
          {datos.lineas.map((linea, i) => (
            <li key={i}>
              <span className="unidades">{numero(linea.cantidad_mil)}</span>
              <div>
                <strong>{linea.nombre}</strong>
                {linea.opciones.length > 0 && <small>{linea.opciones.join(', ')}</small>}
                {linea.nota !== null && <small>{linea.nota}</small>}
              </div>
              <span className="importe">{soles(linea.total_cent)}</span>
            </li>
          ))}
        </ul>
        <dl className="cuenta">
          {datos.icbper_cent > 0 && (
            <div>
              <dt>Bolsas</dt>
              <dd>{soles(datos.icbper_cent)}</dd>
            </div>
          )}
          {datos.canal === 'delivery' && (
            <div>
              <dt>Envío</dt>
              <dd>{soles(datos.envio_cent)}</dd>
            </div>
          )}
          <div>
            <dt>{datos.forma_de_pago === 'al_recibir' ? 'Pagas al recibir' : 'Pagas en caja'}</dt>
            <dd>{soles(datos.total_cent)}</dd>
          </div>
        </dl>
        {!caido && datos.estado !== 'entregado' && (
          <p className="tenue">Guarda esta página: aquí ves cómo va tu pedido.</p>
        )}
        {datos.puede_cancelar && (
          <Dejar
            ruta={`${ruta}/cancelacion`}
            texto="Cancelar pedido"
            pregunta="¿Cancelar tu pedido?"
            alTerminar={volver}
          />
        )}
      </main>
    </Marco>
  );
}

const TITULOS: Record<ReservaSeguida['estado'], string> = {
  pendiente: 'Falta que el local la confirme',
  confirmada: 'Tu mesa está reservada',
  llego: 'Gracias por venir',
  no_llego: 'La reserva venció',
  cancelada: 'Reserva cancelada',
};
const cuando = new Intl.DateTimeFormat('es-PE', {
  timeZone: 'America/Lima',
  weekday: 'long',
  day: 'numeric',
  month: 'long',
});
const aLas = new Intl.DateTimeFormat('es-PE', {
  timeZone: 'America/Lima',
  hour: '2-digit',
  minute: '2-digit',
  hourCycle: 'h23',
});

export function SeguirReserva() {
  const { ruta, datos, problema, volver } = useSeguimiento<ReservaSeguida>('reservas');
  if (datos === undefined) return <Espera problema={problema} volver={volver} />;
  const inicio = new Date(datos.inicio);
  const caida = datos.estado === 'cancelada' || datos.estado === 'no_llego';
  const Icono = caida ? CalendarX : CalendarCheck;
  return (
    <Marco lugar={datos} placa={<Placa rotulo="Hora" valor={aLas.format(inicio)} />}>
      <main className="cuerpo formulario">
        <Mensaje icono={<Icono size={32} aria-hidden />} titulo={TITULOS[datos.estado]}>
          {datos.motivo !== null && <p>{datos.motivo}</p>}
          {datos.mensaje !== null && <p>{datos.mensaje}</p>}
        </Mensaje>
        <dl className="cuenta">
          <div>
            <dt>Día</dt>
            <dd>{cuando.format(inicio)}</dd>
          </div>
          <div>
            <dt>Personas</dt>
            <dd>{datos.personas}</dd>
          </div>
          {datos.ambiente !== null && (
            <div>
              <dt>Ambiente</dt>
              <dd>{datos.ambiente}</dd>
            </div>
          )}
        </dl>
        {!caida && datos.estado !== 'llego' && (
          <p className="tenue">Guarda esta página: aquí ves si algo cambia.</p>
        )}
        {datos.puede_cancelar && (
          <Dejar
            ruta={`${ruta}/cancelacion`}
            texto="Cancelar reserva"
            pregunta="¿Cancelar tu reserva?"
            alTerminar={volver}
          />
        )}
      </main>
    </Marco>
  );
}

const FIN_DE_LA_FILA = {
  sentado: 'Buen provecho',
  se_fue: 'Ya no estás en la fila',
  cancelo: 'Saliste de la fila',
};

export function SeguirFila() {
  const { ruta, datos, problema, volver } = useSeguimiento<FilaSeguida>('fila');
  if (datos === undefined) return <Espera problema={problema} volver={volver} />;
  const espera =
    datos.estimado_min === null
      ? 'El personal te dirá cuánto falta.'
      : `Falta aproximadamente ${String(datos.estimado_min)} min.`;
  return (
    <Marco
      lugar={datos}
      placa={datos.posicion !== null && <Placa rotulo="Tu lugar" valor={datos.posicion} />}
    >
      <main className={clases('cuerpo formulario', datos.avisado && 'llamado')}>
        {datos.resultado !== null ? (
          <Mensaje titulo={FIN_DE_LA_FILA[datos.resultado]} />
        ) : datos.avisado ? (
          <Mensaje icono={<Check size={32} aria-hidden />} titulo="Tu mesa está lista">
            <p>Acércate a la entrada.</p>
          </Mensaje>
        ) : (
          <Mensaje titulo={espera}>
            <p>Deja esta página abierta. Te avisamos aquí cuando tu mesa esté lista.</p>
          </Mensaje>
        )}
        {datos.resultado === null && (
          <Dejar
            ruta={`${ruta}/salida`}
            texto="Salir de la fila"
            pregunta="¿Salir de la fila?"
            alTerminar={volver}
          />
        )}
      </main>
    </Marco>
  );
}
