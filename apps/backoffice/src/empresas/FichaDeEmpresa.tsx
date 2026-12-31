import { useConsulta, useEnvio } from '@panel/api/contexto';
import { RUTAS } from '@panel/api/rutas';
import { useAvisar } from '@panel/componentes/Avisos';
import { Boton } from '@panel/componentes/Boton';
import { Detalle } from '@panel/componentes/Detalle';
import { SegunConsulta, Vacio } from '@panel/componentes/Estados';
import { TablaCompleta } from '@panel/componentes/tabla/conexiones';
import { Tarjeta } from '@panel/componentes/Tarjeta';
import { FormularioCorto } from '@panel/formulario/FormularioCorto';
import { fechaCorta, soles } from '@panel/util/formato';
import { Download, History, KeyRound, Store } from 'lucide-react';
import { useState } from 'react';
import { useParams } from 'react-router';
import { EnlaceDeAcceso, type Enlace } from '../estructura/EnlaceDeAcceso';
import { deMilesimos } from '../inteligencia/importe';
import {
  CAMPOS_DE_SUSCRIPCION,
  nombreDe,
  nombreDeEstado,
  nombreDePlan,
  type Ficha,
} from './empresa';
import { EstadoDeEmpresa } from './EstadoDeEmpresa';
import { Exportar } from './Exportar';

const mensualidad = (centimos: number | null) =>
  centimos === null ? 'Sin definir' : soles(centimos);

function Administrador({ ficha }: { ficha: Ficha }) {
  const { administrador: persona } = ficha;
  if (persona === null) return 'Sin administrador';
  return (
    <>
      {persona.nombre}
      {persona.correo !== null && `, ${persona.correo}`}
      {!persona.ya_entro && <span className="insignia insignia-atencion">Aún no entra</span>}
    </>
  );
}

function Contenido({ ficha, recargar }: { ficha: Ficha; recargar: () => void }) {
  const [abierto, setAbierto] = useState<'suscripcion' | 'exportar' | Enlace | null>(null);
  const { enviar, enviando } = useEnvio();
  const avisar = useAvisar();
  const ruta = `${RUTAS.empresas.ruta}/${String(ficha.id)}`;
  const cerrar = () => {
    setAbierto(null);
  };
  const crearEnlace = async () => {
    const hecho = await enviar('crear', `${ruta}/enlace`, {}, ({ detalle }) => {
      avisar('mal', detalle);
    });
    if (hecho !== null) setAbierto(hecho.respuesta as Enlace);
  };
  const conEnlace = ficha.administrador?.ya_entro === false && ficha.administrador.correo !== null;
  return (
    <>
      <Detalle
        titulo={nombreDe(ficha)}
        acciones={
          <>
            {conEnlace && (
              <Boton
                icono={KeyRound}
                motivo={enviando ? 'Creando el enlace' : null}
                onClick={() => {
                  void crearEnlace();
                }}
              >
                Nuevo enlace
              </Boton>
            )}
            <Boton
              icono={Download}
              onClick={() => {
                setAbierto('exportar');
              }}
            >
              Descargar datos
            </Boton>
            <Boton
              variante="principal"
              onClick={() => {
                setAbierto('suscripcion');
              }}
            >
              Cambiar suscripción
            </Boton>
          </>
        }
        datos={[
          {
            nombre: 'Estado',
            valor: <EstadoDeEmpresa estado={ficha.estado_suscripcion} />,
          },
          { nombre: 'Plan', valor: nombreDePlan(ficha.plan) },
          { nombre: 'Mensualidad', valor: mensualidad(ficha.mensualidad_cent) },
          { nombre: 'RUC', valor: ficha.ruc },
          { nombre: 'Razón social', valor: ficha.razon_social },
          { nombre: 'Administrador', valor: <Administrador ficha={ficha} /> },
          {
            nombre: 'Firmó',
            valor: ficha.firmada_en === null ? 'Sin fecha' : fechaCorta(ficha.firmada_en),
          },
          { nombre: 'Se creó', valor: fechaCorta(ficha.creado_en) },
          {
            nombre: 'Inteligencia artificial este mes',
            valor: `${deMilesimos(ficha.ia.costo_mc)} de ${deMilesimos(ficha.ia.tope_mc)}`,
          },
        ]}
      />
      <Tarjeta titulo="Locales">
        <TablaCompleta
          nombre="Locales"
          consulta={{ tipo: 'lista', datos: ficha, recargar }}
          filasDe={ficha.locales_detalle}
          vacia="Todavía no creó ningún local"
          icono={Store}
          claveDe={({ id }) => String(id)}
          sinDetalle="El restaurante administra sus locales"
          columnas={[
            { id: 'nombre', titulo: 'Local', valor: ({ nombre }) => nombre },
            { id: 'direccion', titulo: 'Dirección', valor: ({ direccion }) => direccion },
            {
              id: 'activo',
              titulo: 'Estado',
              valor: ({ activo }) => (activo ? 'Abierto' : 'Archivado'),
            },
            {
              id: 'ultimo',
              titulo: 'Último día con ventas',
              valor: ({ ultimo_dia: dia }) => dia,
              celda: ({ ultimo_dia: dia }) => (dia === null ? 'Sin ventas' : fechaCorta(dia)),
            },
          ]}
        />
      </Tarjeta>
      <Tarjeta titulo="Cambios de la suscripción">
        {ficha.cambios.length === 0 ? (
          <Vacio icono={History} titulo="Todavía no hubo cambios" />
        ) : (
          <ol className="notas">
            {ficha.cambios.map((cambio) => (
              <li key={cambio.id}>
                <b>
                  {nombreDeEstado(cambio.estado)}, plan {nombreDePlan(cambio.plan)},{' '}
                  {cambio.mensualidad_cent === null
                    ? 'sin mensualidad'
                    : soles(cambio.mensualidad_cent)}
                </b>
                <p>{cambio.motivo}</p>
                <small>
                  {cambio.hecho_por}, {fechaCorta(cambio.creado_en)}
                </small>
              </li>
            ))}
          </ol>
        )}
      </Tarjeta>
      {abierto === 'suscripcion' && (
        <FormularioCorto
          titulo="Cambiar suscripción"
          campos={CAMPOS_DE_SUSCRIPCION}
          inicial={{
            plan: ficha.plan,
            estado_suscripcion: ficha.estado_suscripcion,
            mensualidad_cent: ficha.mensualidad_cent,
          }}
          ruta={`${ruta}/suscripcion`}
          hecho="La suscripción quedó actualizada"
          alCerrar={cerrar}
          alTerminar={() => {
            cerrar();
            recargar();
          }}
        />
      )}
      {abierto === 'exportar' && <Exportar id={ficha.id} ruc={ficha.ruc} alCerrar={cerrar} />}
      {abierto !== null && typeof abierto === 'object' && (
        <EnlaceDeAcceso
          de={ficha.administrador?.nombre ?? 'su administrador'}
          enlace={abierto}
          alCerrar={cerrar}
        />
      )}
    </>
  );
}

export function FichaDeEmpresa() {
  const { id = '' } = useParams();
  const consulta = useConsulta<Ficha>('empresas', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="Restaurante">
      {(ficha) => (
        <Contenido
          ficha={ficha}
          recargar={consulta.tipo === 'lista' ? consulta.recargar : () => undefined}
        />
      )}
    </SegunConsulta>
  );
}
