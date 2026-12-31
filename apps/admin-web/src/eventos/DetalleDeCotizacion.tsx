import { Contact } from 'lucide-react';
import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { useConsulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { useConFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { useNombres } from '../recursos/useTodo';
import { fechaCorta, porcentaje, soles } from '../util/formato';
import { AccionesDeCotizacion } from './AccionesDeCotizacion';
import { Adelantos } from './Adelantos';
import { Cargos, Platos } from './Contenido';
import { nombreDelEstado, type Costos, type Cotizacion } from './tipos';

const SIN_CALCULAR = 'Sin calcular';
const enSoles = (valor: number | null) => (valor === null ? SIN_CALCULAR : soles(valor));
const enPorcentaje = (valor: number | null) => (valor === null ? SIN_CALCULAR : porcentaje(valor));

function Margen({ costos, estado }: { costos: Costos; estado: string }) {
  const faltan = costos.platos_sin_costo;
  return (
    <Tarjeta
      titulo="Lo que te deja"
      explica="Precio sin IGV menos el costo. El de los platos sale de sus recetas vigentes."
    >
      <dl className="datos">
        <div>
          <dt>Costo previsto</dt>
          <dd>{soles(costos.proyectado_cent)}</dd>
        </div>
        <div>
          <dt>Ganancia prevista</dt>
          <dd>{enSoles(costos.ganancia_proyectada_cent)}</dd>
        </div>
        <div>
          <dt>Margen previsto</dt>
          <dd>{enPorcentaje(costos.margen_proyectado_bp)}</dd>
        </div>
        {estado === 'cerrada' && (
          <>
            <div>
              <dt>Costo real</dt>
              <dd>{enSoles(costos.real_cent)}</dd>
            </div>
            <div>
              <dt>Ganancia real</dt>
              <dd>{enSoles(costos.ganancia_real_cent)}</dd>
            </div>
            <div>
              <dt>Margen real</dt>
              <dd>{enPorcentaje(costos.margen_real_bp)}</dd>
            </div>
          </>
        )}
      </dl>
      {faltan > 0 && (
        <p className="nota-al-pie">
          {faltan === 1
            ? 'Falta el costo de un plato. Completa su receta o escríbelo.'
            : `Falta el costo de ${String(faltan)} platos. Completa sus recetas o escríbelo.`}
        </p>
      )}
    </Tarjeta>
  );
}

function ClienteDelEvento({
  cotizacion,
  recargar,
}: {
  cotizacion: Cotizacion;
  recargar: () => void;
}) {
  const conFiltros = useConFiltros();
  const { capacidadesDeEmpresa } = useSesion();
  const [abierto, setAbierto] = useState(false);
  if (!capacidadesDeEmpresa.has('configuracion.editar')) return <>{cotizacion.cliente_nombre}</>;
  if (cotizacion.cliente_id !== null) {
    return (
      <Link to={conFiltros(`/clientes/${String(cotizacion.cliente_id)}`)}>
        {cotizacion.cliente_nombre}
      </Link>
    );
  }
  return (
    <span className="valor-con-accion">
      {cotizacion.cliente_nombre}
      {cotizacion.estado === 'borrador' && (
        <Boton
          icono={Contact}
          nombre="Unir con su ficha de cliente"
          variante="tenue"
          onClick={() => {
            setAbierto(true);
          }}
        />
      )}
      {abierto && (
        <FormularioCorto
          titulo="Unir con su ficha"
          campos={[
            {
              clave: 'cliente_id',
              etiqueta: 'Cliente',
              tipo: 'relacion',
              recurso: 'clientes',
              obligatorio: true,
            },
          ]}
          metodo="modificar"
          ruta={`${RUTAS.cotizaciones.ruta}/${String(cotizacion.id)}`}
          hecho="La cotización quedó en su ficha."
          alCerrar={() => {
            setAbierto(false);
          }}
          alTerminar={() => {
            setAbierto(false);
            recargar();
          }}
        />
      )}
    </span>
  );
}

function Ficha({ cotizacion, recargar }: { cotizacion: Cotizacion; recargar: () => void }) {
  const { locales } = useSesion();
  const ambientes = useNombres('ambientes', { local_id: cotizacion.local_id });
  const local = locales.find(({ id }) => id === String(cotizacion.local_id));
  const horas = cotizacion.duracion_horas;
  return (
    <>
      <Detalle
        titulo={`${cotizacion.tipo_evento}, ${cotizacion.codigo}`}
        estado={nombreDelEstado(cotizacion.estado)}
        datos={[
          {
            nombre: 'Para quién',
            valor: <ClienteDelEvento cotizacion={cotizacion} recargar={recargar} />,
          },
          { nombre: 'Fecha', valor: fechaCorta(cotizacion.fecha_evento) },
          { nombre: 'Duración', valor: `${String(horas)} ${horas === 1 ? 'hora' : 'horas'}` },
          { nombre: 'Personas', valor: String(cotizacion.personas) },
          {
            nombre: 'Lugar',
            valor:
              cotizacion.ambiente_id === null
                ? (local?.nombre ?? 'Sin ambiente')
                : [local?.nombre, ambientes.get(String(cotizacion.ambiente_id))]
                    .filter((parte) => parte !== undefined)
                    .join(', '),
          },
          { nombre: 'Vigente hasta', valor: fechaCorta(cotizacion.vigente_hasta) },
          { nombre: 'Total', valor: soles(cotizacion.total_cent) },
          { nombre: 'Por persona', valor: soles(cotizacion.por_persona_cent) },
          ...(cotizacion.cancelada_motivo === null
            ? []
            : [{ nombre: 'Por qué se canceló', valor: cotizacion.cancelada_motivo }]),
        ]}
      >
        <AccionesDeCotizacion cotizacion={cotizacion} recargar={recargar} />
      </Detalle>
      <div className="bloques">
        <Platos cotizacion={cotizacion} recargar={recargar} />
        <Cargos cotizacion={cotizacion} recargar={recargar} />
        {cotizacion.costos !== null && (
          <Margen costos={cotizacion.costos} estado={cotizacion.estado} />
        )}
        <Adelantos cotizacion={cotizacion} recargar={recargar} />
      </div>
    </>
  );
}

export function DetalleDeCotizacion() {
  const { id = '' } = useParams();
  const consulta = useConsulta<Cotizacion>('cotizaciones', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="Sus datos aparecerán aquí">
      {(cotizacion) => (
        <Ficha
          key={cotizacion.id}
          cotizacion={cotizacion}
          recargar={() => {
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </SegunConsulta>
  );
}
