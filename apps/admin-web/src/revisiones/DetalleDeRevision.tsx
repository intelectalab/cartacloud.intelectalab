import { CircleCheck } from 'lucide-react';
import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { useConsulta } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { Boton } from '../componentes/Boton';
import { Detalle } from '../componentes/Detalle';
import { SegunConsulta } from '../componentes/Estados';
import { Tarjeta } from '../componentes/Tarjeta';
import { useConFiltros } from '../estructura/filtros';
import { puedeVer, useSesion } from '../estructura/sesion';
import { FormularioCorto } from '../formulario/FormularioCorto';
import { fechaCorta, soles } from '../util/formato';
import type { RevisionCompleta } from './tipos';

const NOTA = [
  {
    clave: 'nota',
    etiqueta: 'Qué revisaste',
    tipo: 'parrafo',
    maximo: 500,
    obligatorio: true,
    ayuda: 'Queda guardada con tu nombre.',
  },
] as const;

function Venta({ venta }: { venta: NonNullable<RevisionCompleta['venta']> }) {
  return (
    <Tarjeta titulo="La venta">
      <dl className="datos">
        {[
          { nombre: 'Total', valor: soles(venta.total_cent) },
          {
            nombre: 'Cobrada',
            valor: venta.cobrada_en === null ? 'Sin cobrar' : fechaCorta(venta.cobrada_en),
          },
          { nombre: 'Pedido', valor: venta.numero_pedido ?? 'Sin número' },
          { nombre: 'Caja', valor: venta.caja ?? 'Sin dato' },
          { nombre: 'Cobró', valor: venta.cajero ?? 'Sin dato' },
          {
            nombre: 'Comprobantes',
            valor: venta.comprobantes.join(', ') || 'Ninguno',
          },
        ].map(({ nombre, valor }) => (
          <div key={nombre}>
            <dt>{nombre}</dt>
            <dd>{valor}</dd>
          </div>
        ))}
      </dl>
    </Tarjeta>
  );
}

function Ficha({ revision, recargar }: { revision: RevisionCompleta; recargar: () => void }) {
  const sesion = useSesion();
  const conFiltros = useConFiltros();
  const [resolviendo, setResolviendo] = useState(false);
  const resuelta = revision.resuelto_en !== null;
  return (
    <>
      <Detalle
        titulo={revision.titulo}
        estado={resuelta ? 'Resuelto' : 'Por revisar'}
        datos={[
          { nombre: 'Qué pasó', valor: revision.que_paso },
          { nombre: 'Qué hacer', valor: revision.que_hacer },
          { nombre: 'Local', valor: revision.local },
          { nombre: 'Fecha', valor: fechaCorta(revision.creado_en) },
          ...(revision.equipo === null ? [] : [{ nombre: 'Equipo', valor: revision.equipo }]),
          ...(revision.turno_id !== null && puedeVer(sesion, 'caja')
            ? [
                {
                  nombre: 'Turno',
                  valor: (
                    <Link to={conFiltros(`/caja/turnos/${revision.turno_id}`)}>Ver el turno</Link>
                  ),
                },
              ]
            : []),
          ...(revision.insumo_id !== null && puedeVer(sesion, 'insumos')
            ? [
                {
                  nombre: 'Insumo',
                  valor: (
                    <Link to={conFiltros(`/insumos/lista/${String(revision.insumo_id)}`)}>
                      Ver el insumo
                    </Link>
                  ),
                },
              ]
            : []),
          ...(revision.resuelto_en === null
            ? []
            : [
                {
                  nombre: 'Se resolvió',
                  valor:
                    revision.resuelto_por === null
                      ? `Solo, ${fechaCorta(revision.resuelto_en)}`
                      : `${revision.resuelto_por}, ${fechaCorta(revision.resuelto_en)}`,
                },
                ...(revision.nota === null ? [] : [{ nombre: 'Nota', valor: revision.nota }]),
              ]),
        ]}
        acciones={
          !resuelta && (
            <Boton
              icono={CircleCheck}
              variante="principal"
              onClick={() => {
                setResolviendo(true);
              }}
            >
              Marcar como resuelto
            </Boton>
          )
        }
      />
      {revision.venta !== null && <Venta venta={revision.venta} />}
      {resolviendo && (
        <FormularioCorto
          titulo="Marcar como resuelto"
          campos={NOTA}
          ruta={`${RUTAS.revisiones.ruta}/${String(revision.id)}/resolucion`}
          hecho="El caso quedó resuelto."
          alCerrar={() => {
            setResolviendo(false);
          }}
          alTerminar={() => {
            setResolviendo(false);
            recargar();
          }}
        />
      )}
    </>
  );
}

export function DetalleDeRevision() {
  const { id = '' } = useParams();
  const consulta = useConsulta<RevisionCompleta>('revisiones', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="El caso aparecerá aquí">
      {(revision) => (
        <Ficha
          revision={revision}
          recargar={() => {
            if (consulta.tipo === 'lista') consulta.recargar();
          }}
        />
      )}
    </SegunConsulta>
  );
}
