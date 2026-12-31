import { Ban, CalendarClock, Check, DoorOpen, Plus, UserX } from 'lucide-react';
import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router';
import { useConsulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta } from '../componentes/Estados';
import { ParaCopiar } from '../componentes/ParaCopiar';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { Tarjeta } from '../componentes/Tarjeta';
import { useConFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { comoTexto, type DefinicionDeCampo } from '../formulario/campos';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { PasosDeEstado, type Paso } from './PasosDeEstado';
import { ESTADOS_DE_RESERVA, momento, nombreEn, type EstadoDeReserva, type Reserva } from './tipos';

const CAMPOS: DefinicionDeCampo[] = [
  { clave: 'nombre', etiqueta: 'Nombre', tipo: 'texto', obligatorio: true, maximo: 80 },
  { clave: 'telefono', etiqueta: 'Teléfono', tipo: 'texto', maximo: 20, mitad: true },
  {
    clave: 'personas',
    etiqueta: 'Personas',
    tipo: 'entero',
    minimo: 1,
    maximo: 100,
    obligatorio: true,
    mitad: true,
  },
  { clave: 'cuando', etiqueta: 'Día y hora', tipo: 'fecha_hora', obligatorio: true },
  {
    clave: 'ambiente_id',
    etiqueta: 'Ambiente',
    tipo: 'relacion',
    recurso: 'ambientes',
    sinCrear: true,
    obligatorio: true,
  },
  { clave: 'nota', etiqueta: 'Nota', tipo: 'parrafo', maximo: 200 },
];

const PASOS: Partial<Record<EstadoDeReserva, Paso>> = {
  confirmada: { texto: 'Confirmar', icono: Check, hecho: 'La reserva quedó confirmada.' },
  llego: { texto: 'Llegó', icono: DoorOpen, hecho: 'Anotamos que llegó.' },
  no_llego: { texto: 'No llegó', icono: UserX, hecho: 'Anotamos que no llegó.' },
  cancelada: {
    texto: 'Cancelar reserva',
    icono: Ban,
    hecho: 'La reserva quedó cancelada.',
    pregunta: 'Cancelar la reserva',
    efecto: 'La mesa queda libre. Quien reservó verá este motivo en su enlace.',
  },
};

export function ListaDeReservas({ local }: { local: string }) {
  const [creando, setCreando] = useState(false);
  const navegar = useNavigate();
  const conFiltros = useConFiltros();
  const cerrar = () => {
    setCreando(false);
  };
  return (
    <>
      <TablaPorCursor<Reserva>
        nombre="reservas"
        ruta="reservas"
        parametros={{ local_id: local }}
        icono={CalendarClock}
        vacia="Tus próximas reservas aparecerán aquí"
        filtros={[{ id: 'estado', nombre: 'Estado', opciones: ESTADOS_DE_RESERVA }]}
        claveDe={({ id }) => String(id)}
        destinoDe={({ id }) => `/canales/reservas/${String(id)}`}
        columnas={[
          { id: 'inicio', titulo: 'Día y hora', valor: ({ inicio }) => momento(inicio) },
          { id: 'nombre', titulo: 'A nombre de', valor: ({ nombre }) => nombre },
          {
            id: 'personas',
            titulo: 'Personas',
            numerica: true,
            valor: ({ personas }) => personas,
          },
          {
            id: 'ambiente',
            titulo: 'Ambiente',
            valor: ({ ambiente }) => ambiente ?? 'Sin ambiente',
          },
          {
            id: 'estado',
            titulo: 'Estado',
            valor: ({ estado, origen }) =>
              origen === 'evento' ? 'Evento' : nombreEn(ESTADOS_DE_RESERVA, estado),
          },
        ]}
        accionPrincipal={
          <Boton
            icono={Plus}
            variante="principal"
            onClick={() => {
              setCreando(true);
            }}
          >
            Nueva reserva
          </Boton>
        }
      />
      {creando && (
        <FormularioCorto
          titulo="Nueva reserva"
          campos={CAMPOS}
          ruta={RUTAS.reservas.ruta}
          hecho="La mesa quedó reservada."
          cuerpoDe={({ cuando, ...datos }) => {
            const [fecha = '', hora = ''] = comoTexto(cuando).split('T');
            return { ...datos, local_id: Number(local), fecha, hora: hora.slice(0, 5) };
          }}
          alCerrar={cerrar}
          alTerminar={(creada) => {
            void navegar(conFiltros(`/canales/reservas/${String((creada as Reserva).id)}`));
          }}
        />
      )}
    </>
  );
}

function Ficha({ reserva, recargar }: { reserva: Reserva; recargar: () => void }) {
  const conFiltros = useConFiltros();
  const { capacidades } = useSesion();
  return (
    <>
      <Detalle
        titulo={reserva.nombre}
        estado={nombreEn(ESTADOS_DE_RESERVA, reserva.estado)}
        datos={[
          { nombre: 'Día y hora', valor: momento(reserva.inicio) },
          { nombre: 'Personas', valor: String(reserva.personas) },
          { nombre: 'Ambiente', valor: reserva.ambiente ?? 'Sin ambiente' },
          { nombre: 'Teléfono', valor: reserva.telefono ?? 'Sin teléfono' },
          ...(reserva.nota === null ? [] : [{ nombre: 'Nota', valor: reserva.nota }]),
          ...(reserva.motivo === null ? [] : [{ nombre: 'Motivo', valor: reserva.motivo }]),
        ]}
      >
        <div className="acciones-varias">
          <PasosDeEstado
            ruta={`${RUTAS.reservas.ruta}/${String(reserva.id)}/estado`}
            siguientes={reserva.puede_pasar_a}
            pasos={PASOS}
            recargar={recargar}
          />
          {reserva.cotizacion_id !== null && capacidades.has('configuracion.editar') && (
            <Link
              className="boton boton-secundario"
              to={conFiltros(`/eventos/cotizaciones/${String(reserva.cotizacion_id)}`)}
            >
              Ver el evento
            </Link>
          )}
        </div>
      </Detalle>
      {reserva.enlace !== null && (
        <Tarjeta
          titulo="Enlace de la reserva"
          explica="Compártelo con quien reservó: ahí ve su estado y puede cancelar."
        >
          <ParaCopiar nombre="Enlace de la reserva" texto={reserva.enlace} />
        </Tarjeta>
      )}
    </>
  );
}

export function DetalleDeReserva() {
  const { id = '' } = useParams();
  const consulta = useConsulta<Reserva>('reservas', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="Sus datos aparecerán aquí">
      {(reserva) => (
        <Ficha
          reserva={reserva}
          recargar={() => {
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </SegunConsulta>
  );
}
