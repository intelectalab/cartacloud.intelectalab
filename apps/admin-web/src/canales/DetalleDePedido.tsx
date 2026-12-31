import {
  Ban,
  Bike,
  Check,
  ChefHat,
  CircleX,
  HandPlatter,
  PackageCheck,
  RefreshCw,
} from 'lucide-react';
import { useState } from 'react';
import { useParams } from 'react-router';
import { useConsulta, useEnvio, usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta } from '../componentes/Estados';
import { ListaDesplegable } from '../componentes/ListaDesplegable';
import { ParaCopiar } from '../componentes/ParaCopiar';
import { Tarjeta } from '../componentes/Tarjeta';
import { numero, soles } from '../util/formato';
import { PasosDeEstado, type Paso } from './PasosDeEstado';
import {
  CANALES_PROPIOS,
  ESTADOS_DE_PEDIDO,
  momento,
  nombreEn,
  type EstadoDePedido,
  type Pedido,
} from './tipos';

const EFECTO = 'Quien pidió verá este motivo en su enlace.';
const PASOS: Partial<Record<EstadoDePedido, Paso>> = {
  recibido: { texto: 'Confirmar', icono: Check, hecho: 'El pedido quedó confirmado.' },
  en_cocina: { texto: 'En cocina', icono: ChefHat, hecho: 'El pedido está en cocina.' },
  listo: { texto: 'Listo', icono: HandPlatter, hecho: 'El pedido está listo.' },
  en_camino: { texto: 'Sale a reparto', icono: Bike, hecho: 'El pedido va en camino.' },
  entregado: { texto: 'Entregado', icono: PackageCheck, hecho: 'El pedido quedó entregado.' },
  rechazado: {
    texto: 'Rechazar',
    icono: CircleX,
    hecho: 'El pedido quedó rechazado.',
    pregunta: 'Rechazar el pedido',
    efecto: EFECTO,
  },
  cancelado: {
    texto: 'Cancelar pedido',
    icono: Ban,
    hecho: 'El pedido quedó cancelado.',
    pregunta: 'Cancelar el pedido',
    efecto: EFECTO,
  },
};

interface Repartidor {
  id: number;
  nombre: string;
  puesto: string | null;
}

function Reparto({ pedido, recargar }: { pedido: Pedido; recargar: () => void }) {
  const ruta = `${RUTAS.pedidosEnLinea.ruta}/repartidores`;
  const consulta = usePeticion(
    'pedidosEnLinea',
    JSON.stringify([ruta, pedido.local_id]),
    (cliente, senal) =>
      cliente.leer<{ datos: Repartidor[] }>(ruta, { local_id: pedido.local_id }, senal),
  );
  const { enviar } = useEnvio();
  const avisar = useAvisar();
  const [elegido, setElegido] = useState(pedido.repartidor_id);
  const asignar = async (id: number) => {
    const anterior = elegido;
    setElegido(id);
    const hecho = await enviar(
      'crear',
      `${RUTAS.pedidosEnLinea.ruta}/${pedido.id}/repartidor`,
      { repartidor_id: id },
      ({ detalle }) => {
        avisar('mal', detalle);
      },
    );
    if (hecho === null) {
      setElegido(anterior);
      return;
    }
    avisar('bien', 'El repartidor quedó asignado.');
    recargar();
  };
  return (
    <SegunConsulta consulta={consulta} espera="Tu personal aparecerá aquí">
      {({ datos }) => (
        <ListaDesplegable
          nombre="Repartidor"
          valor={elegido === null ? null : String(elegido)}
          opciones={datos.map(({ id, nombre, puesto }) => ({
            valor: String(id),
            nombre,
            ...(puesto === null ? {} : { detalle: puesto }),
          }))}
          sinOpciones="Todavía no hay personal en este local"
          alElegir={(id) => {
            void asignar(Number(id));
          }}
        />
      )}
    </SegunConsulta>
  );
}

function Ficha({ pedido, recargar }: { pedido: Pedido; recargar: () => void }) {
  const siHay = (nombre: string, valor: string | null) =>
    valor === null || valor === '' ? [] : [{ nombre, valor }];
  const abierto = pedido.puede_pasar_a.length > 0;
  return (
    <>
      <Detalle
        titulo={`Pedido ${pedido.codigo}`}
        estado={nombreEn(ESTADOS_DE_PEDIDO, pedido.estado)}
        datos={[
          { nombre: 'Cómo pidió', valor: nombreEn(CANALES_PROPIOS, pedido.canal) },
          ...siHay('Mesa', pedido.mesa === null ? null : String(pedido.mesa)),
          { nombre: 'Hora', valor: momento(pedido.creado_en) },
          ...siHay('Para', pedido.nombre),
          ...siHay('Teléfono', pedido.telefono),
          ...siHay('Zona', pedido.zona_nombre),
          ...siHay('Dirección', pedido.direccion),
          ...siHay('Referencia', pedido.referencia),
          ...siHay('Repartidor', pedido.repartidor),
          ...siHay('Nota', pedido.nota),
          ...siHay('Motivo', pedido.motivo),
          {
            nombre: 'Pago',
            valor:
              pedido.venta_id !== null
                ? 'Cobrado'
                : pedido.forma_de_pago === 'al_recibir'
                  ? 'Al recibir'
                  : 'En caja',
          },
        ]}
      >
        <div className="acciones-varias">
          <PasosDeEstado
            ruta={`${RUTAS.pedidosEnLinea.ruta}/${pedido.id}/estado`}
            siguientes={pedido.puede_pasar_a}
            pasos={PASOS}
            recargar={recargar}
          />
          <Boton icono={RefreshCw} variante="tenue" nombre="Actualizar" onClick={recargar} />
        </div>
      </Detalle>
      <div className="bloques">
        <Tarjeta titulo="Lo que pidió">
          <ul className="lineas-de-pedido">
            {pedido.lineas.map((linea) => (
              <li key={linea.id}>
                <span>{numero(linea.cantidad_mil)}</span>
                <div>
                  <strong>{linea.nombre}</strong>
                  {linea.opciones.length > 0 && (
                    <small>{linea.opciones.map(({ nombre }) => nombre).join(', ')}</small>
                  )}
                  {linea.nota !== null && <small>{linea.nota}</small>}
                </div>
                <span>{soles(linea.total_cent)}</span>
              </li>
            ))}
          </ul>
          <dl className="datos">
            {pedido.icbper_cent > 0 && (
              <div>
                <dt>Bolsas ({pedido.bolsas})</dt>
                <dd>{soles(pedido.icbper_cent)}</dd>
              </div>
            )}
            {pedido.canal === 'delivery' && (
              <div>
                <dt>Envío</dt>
                <dd>{soles(pedido.envio_cent)}</dd>
              </div>
            )}
            <div>
              <dt>Total</dt>
              <dd>{soles(pedido.total_cent)}</dd>
            </div>
          </dl>
        </Tarjeta>
        {pedido.canal === 'delivery' && abierto && (
          <Tarjeta titulo="Quién lo lleva">
            <Reparto pedido={pedido} recargar={recargar} />
          </Tarjeta>
        )}
        <Tarjeta
          titulo="Enlace de seguimiento"
          explica="Muestra cómo va el pedido, sin contraseña."
        >
          <ParaCopiar nombre="Enlace de seguimiento" texto={pedido.enlace} />
        </Tarjeta>
      </div>
    </>
  );
}

export function DetalleDePedido() {
  const { id = '' } = useParams();
  const consulta = useConsulta<Pedido>('pedidosEnLinea', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="Sus datos aparecerán aquí">
      {(pedido) => (
        <Ficha
          pedido={pedido}
          recargar={() => {
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </SegunConsulta>
  );
}
