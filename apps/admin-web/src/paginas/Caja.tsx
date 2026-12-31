import { BadgeCheck, CloudUpload, Gift, ReceiptText, TriangleAlert } from 'lucide-react';
import { useConsulta, type Consulta } from '../api/contexto';
import { Arqueos } from '../caja/Arqueos';
import { Cajas } from '../caja/Cajas';
import { useEstadoDeCajas } from '../caja/estadoDeCajas';
import type { EstadoDeCaja } from '../caja/tipos';
import { SegunConsulta } from '../componentes/Estados';
import { Informacion } from '../componentes/Informacion';
import { Pestanas } from '../componentes/Pestanas';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { Cifras } from '../componentes/Tarjeta';
import { PorAtender } from '../comprobantes/PorAtender';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { Barras } from '../graficos/Barras';
import { Contador } from '../graficos/Contador';
import { fechaCorta, porcentaje, soles } from '../util/formato';
import { EstadoDeComprobante, ESTADOS, TIPOS, type Comprobante, type Estado } from './comprobantes';

interface Pasivo {
  saldo_total_cent: number;
  por_antiguedad: { tramo: string; saldo_cent: number; tarjetas: number }[];
}

interface CifrasDeComprobantes {
  total: number;
  por_estado: Record<Estado, number>;
}

function Comprobantes({ cajas }: { cajas: readonly EstadoDeCaja[] }) {
  const { local, desde, hasta } = useFiltros();
  return (
    <TablaPorCursor<Comprobante>
      nombre="comprobantes"
      ruta="comprobantes"
      parametros={{ local_id: local, desde, hasta }}
      icono={ReceiptText}
      vacia="Tus boletas, facturas y notas aparecerán aquí"
      filtros={[
        {
          id: 'estado',
          nombre: 'Estado',
          opciones: Object.entries(ESTADOS).map(([valor, { nombre }]) => ({ valor, nombre })),
        },
        {
          id: 'tipo',
          nombre: 'Tipo',
          opciones: (['01', '03', '07'] as const).map((valor) => ({ valor, nombre: TIPOS[valor] })),
        },
        {
          id: 'caja_id',
          nombre: 'Caja',
          opciones: cajas.map(({ id, nombre, local: deLocal }) => ({
            valor: String(id),
            nombre: `${nombre}, ${deLocal}`,
          })),
        },
      ]}
      columnas={[
        { id: 'numero', titulo: 'Número', valor: (comprobante) => comprobante.numero },
        { id: 'tipo', titulo: 'Tipo', valor: ({ tipo }) => TIPOS[tipo] },
        {
          id: 'cliente',
          titulo: 'Cliente',
          valor: ({ cliente_nombre }) => cliente_nombre ?? 'Sin identificar',
        },
        {
          id: 'emitido_en',
          titulo: 'Emitido',
          valor: ({ emitido_en }) => emitido_en,
          celda: ({ emitido_en }) => fechaCorta(emitido_en),
        },
        {
          id: 'estado',
          titulo: 'Estado',
          valor: ({ estado }) => ESTADOS[estado].nombre,
          celda: ({ estado }) => <EstadoDeComprobante estado={estado} />,
        },
        {
          id: 'importe',
          titulo: 'Importe',
          numerica: true,
          valor: ({ importe_total_cent }) => importe_total_cent,
          celda: ({ importe_total_cent }) => soles(importe_total_cent),
        },
      ]}
      claveDe={({ id }) => id}
      destinoDe={({ id }) => `/caja/comprobantes/${encodeURIComponent(id)}`}
    />
  );
}

function TarjetasDeRegalo() {
  const consulta = useConsulta<Pasivo>('tarjetasDeRegalo');
  return (
    <SegunConsulta
      consulta={consulta}
      icono={Gift}
      espera="El saldo de tus tarjetas aparecerá aquí"
      explica="Lo que debes en consumo, según la antigüedad de cada tarjeta."
    >
      {(datos) => (
        <>
          <p className="cifra-suelta">
            <strong>
              <Contador valor={datos.saldo_total_cent} formato={soles} />
            </strong>{' '}
            por consumir
            <Informacion sobre="el saldo por consumir">
              Se convierte en venta cuando se usa la tarjeta.
            </Informacion>
          </p>
          {datos.por_antiguedad.length > 0 && (
            <Barras
              nombre="Saldo por antigüedad"
              barras={datos.por_antiguedad.map(({ tramo, saldo_cent, tarjetas }) => ({
                nombre: tramo,
                valor: saldo_cent,
                texto: soles(saldo_cent),
                detalle: `${String(tarjetas)} ${tarjetas === 1 ? 'tarjeta' : 'tarjetas'} con saldo`,
              }))}
            />
          )}
        </>
      )}
    </SegunConsulta>
  );
}

const REGALO = { id: 'regalo', nombre: 'Tarjetas de regalo', contenido: <TarjetasDeRegalo /> };

function sinSubir(consulta: Consulta<EstadoDeCaja[]>) {
  const explica = 'Lo que las cajas guardan mientras no hay internet. Sube solo cuando vuelve.';
  if (consulta.tipo !== 'lista') return { explica };
  const conEquipo = consulta.datos.filter(({ equipo }) => equipo !== null);
  const informadas = conEquipo.flatMap(({ sin_subir, sin_subir_en }) =>
    sin_subir === null || sin_subir_en === null ? [] : [{ sin_subir, sin_subir_en }],
  );
  const faltan = conEquipo.length - informadas.length;
  const masAntigua = informadas.map(({ sin_subir_en }) => sin_subir_en).sort()[0];
  if (masAntigua === undefined) {
    return {
      explica: `${explica} Ninguna caja lo informó todavía.`,
      valor: <span className="sin-dato">Sin dato</span>,
    };
  }
  return {
    explica: `${explica} Es lo último que informó cada caja, desde el ${fechaCorta(masAntigua)}.`,
    valor: (
      <span>
        <Contador
          valor={informadas.reduce((suma, { sin_subir }) => suma + sin_subir, 0)}
          formato={String}
        />
        {faltan > 0 && (
          <small className="sin-dato">
            {` y ${String(faltan)} ${faltan === 1 ? 'caja' : 'cajas'} sin dato`}
          </small>
        )}
      </span>
    ),
  };
}

function CajaConReportes() {
  const { local, desde, hasta } = useFiltros();
  const cajas = useEstadoDeCajas(local);
  const consulta = useConsulta<CifrasDeComprobantes>('cifrasDeComprobantes', {
    local_id: local,
    desde,
    hasta,
  });
  const cifras = consulta.tipo === 'lista' ? consulta.datos : null;
  return (
    <>
      <Cifras
        cifras={[
          {
            nombre: 'Comprobantes',
            explica: 'Boletas, facturas y notas emitidas en el periodo.',
            destino: '/caja?ver=comprobantes',
            icono: ReceiptText,
            valor: cifras && <Contador valor={cifras.total} formato={String} />,
          },
          {
            nombre: 'Aceptados por SUNAT',
            explica:
              cifras === null
                ? 'Comprobantes que SUNAT ya aceptó.'
                : `${String(cifras.por_estado.aceptado)} de ${String(cifras.total)}. El resto está en camino o por atender.`,
            destino: '/caja?ver=comprobantes&estado=aceptado',
            icono: BadgeCheck,
            valor:
              cifras && cifras.total > 0 ? (
                <Contador
                  valor={Math.floor((cifras.por_estado.aceptado * 10_000) / cifras.total)}
                  formato={porcentaje}
                />
              ) : null,
          },
          {
            nombre: 'Rechazados',
            explica: 'Necesitan que corrijas un dato. Un rechazo nunca detiene la caja.',
            destino: '/caja?ver=comprobantes&estado=rechazado',
            icono: TriangleAlert,
            valor: cifras && <Contador valor={cifras.por_estado.rechazado} formato={String} />,
          },
          {
            nombre: 'Operaciones sin subir',
            destino: '/caja?ver=cajas',
            icono: CloudUpload,
            ...sinSubir(cajas),
          },
        ]}
      />
      <PorAtender />
      <Pestanas
        nombre="Caja y comprobantes"
        pestanas={[
          { id: 'cajas', nombre: 'Cajas', contenido: <Cajas consulta={cajas} /> },
          {
            id: 'comprobantes',
            nombre: 'Comprobantes',
            contenido: <Comprobantes cajas={cajas.tipo === 'lista' ? cajas.datos : []} />,
          },
          { id: 'arqueos', nombre: 'Arqueos', contenido: <Arqueos /> },
          REGALO,
        ]}
      />
    </>
  );
}

export function Caja() {
  if (useSesion().capacidades.has('reporte.operativo')) return <CajaConReportes />;
  return (
    <Pestanas
      nombre="Caja y comprobantes"
      pestanas={[
        { id: 'comprobantes', nombre: 'Comprobantes', contenido: <Comprobantes cajas={[]} /> },
        REGALO,
      ]}
    />
  );
}
