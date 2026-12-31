import { useConsulta } from '@panel/api/contexto';
import { RUTAS } from '@panel/api/rutas';
import { Boton } from '@panel/componentes/Boton';
import { ConfirmarConMotivo } from '@panel/componentes/ConfirmarConMotivo';
import { Detalle } from '@panel/componentes/Detalle';
import { SegunConsulta } from '@panel/componentes/Estados';
import { TablaPorCursor } from '@panel/componentes/tabla/conexiones';
import { Tarjeta } from '@panel/componentes/Tarjeta';
import { fechaCorta } from '@panel/util/formato';
import { Mail, Power, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { Conectar } from './Conectar';
import {
  ESTADOS,
  nombreDeEstado,
  nombreDeTipo,
  tonoDeEstado,
  type Conexion,
  type Envio,
  type Vista,
} from './conexion';

const estadoDe = (conexion: Conexion | null) => {
  if (conexion === null) return { texto: 'Apagado: no sale ningún correo', tono: 'atencion' };
  return conexion.sirve
    ? { texto: 'Encendido', tono: 'bien' }
    : { texto: 'Hay que conectarlo de nuevo', tono: 'mal' };
};

function Contenido({ vista, recargar }: { vista: Vista; recargar: () => void }) {
  const [abierto, setAbierto] = useState<'conectar' | 'apagar' | null>(null);
  const { conexion, detenidos } = vista;
  const estado = estadoDe(conexion);
  const cerrar = () => {
    setAbierto(null);
  };
  const terminar = () => {
    cerrar();
    recargar();
  };
  return (
    <>
      {conexion !== null && detenidos > 0 && (
        <ul className="avisos-vigentes" aria-label="Correos detenidos">
          <li>
            <span className="aviso-icono">
              <TriangleAlert size={19} aria-hidden />
            </span>
            <span>
              {detenidos === 1 ? 'Un correo espera' : `${String(detenidos)} correos esperan`} hace
              más de 10 minutos. Pide que revisen el envío automático del servidor.
            </span>
          </li>
        </ul>
      )}
      <Detalle
        titulo="Conexión con Elastic Email"
        acciones={
          <>
            {conexion !== null && (
              <Boton
                icono={Power}
                onClick={() => {
                  setAbierto('apagar');
                }}
              >
                Apagar
              </Boton>
            )}
            <Boton
              icono={Mail}
              variante="principal"
              onClick={() => {
                setAbierto('conectar');
              }}
            >
              {conexion === null ? 'Conectar' : 'Cambiar'}
            </Boton>
          </>
        }
        datos={[
          {
            nombre: 'Correo',
            valor: <span className={`insignia insignia-${estado.tono}`}>{estado.texto}</span>,
          },
          ...(conexion === null
            ? []
            : [
                { nombre: 'Envía desde', valor: `${conexion.nombre}, ${conexion.remitente}` },
                { nombre: 'Se conecta con', valor: conexion.modo === 'api' ? 'Clave API' : 'SMTP' },
                { nombre: 'Se guardó', valor: fechaCorta(conexion.guardada_en) },
              ]),
        ]}
      />
      <Tarjeta
        titulo="Últimos correos"
        explica="Enviado significa que Elastic Email lo aceptó. No guardamos lo que dice cada correo ni la dirección completa."
      >
        <TablaPorCursor<Envio>
          nombre="Últimos correos"
          ruta="correo"
          subruta="envios"
          parametros={{}}
          sinBusqueda="Usa el filtro por estado"
          vacia="Aquí verás cada correo que salga"
          icono={Mail}
          claveDe={({ id }) => id}
          filtros={[{ id: 'estado', nombre: 'Estado', opciones: ESTADOS }]}
          columnas={[
            { id: 'tipo', titulo: 'Aviso', valor: ({ tipo }) => nombreDeTipo(tipo) },
            { id: 'destino', titulo: 'Para', valor: ({ destino }) => destino },
            {
              id: 'estado',
              titulo: 'Estado',
              valor: ({ estado: cual }) => nombreDeEstado(cual),
              celda: ({ estado: cual }) => (
                <span className={`insignia insignia-${tonoDeEstado(cual)}`}>
                  {nombreDeEstado(cual)}
                </span>
              ),
            },
            { id: 'motivo', titulo: 'Detalle', valor: ({ motivo }) => motivo ?? 'Sin problemas' },
            { id: 'fecha', titulo: 'Fecha', valor: ({ creado_en: fecha }) => fechaCorta(fecha) },
          ]}
        />
      </Tarjeta>
      {abierto === 'conectar' && <Conectar vista={vista} alCerrar={cerrar} alTerminar={terminar} />}
      {abierto === 'apagar' && (
        <ConfirmarConMotivo
          titulo="Apagar el correo"
          aceptar="Apagar"
          ruta={`${RUTAS.correo.ruta}/apagado`}
          alCerrar={cerrar}
          alTerminar={terminar}
        >
          No saldrá ningún aviso y se borrará la clave guardada. Para encenderlo, tendrás que
          escribirla otra vez.
        </ConfirmarConMotivo>
      )}
    </>
  );
}

export function Correo() {
  const consulta = useConsulta<Vista>('correo');
  return (
    <SegunConsulta consulta={consulta} espera="Correo">
      {(vista) => (
        <Contenido
          vista={vista}
          recargar={consulta.tipo === 'lista' ? consulta.recargar : () => undefined}
        />
      )}
    </SegunConsulta>
  );
}
