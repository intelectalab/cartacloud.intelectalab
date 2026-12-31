import { BadgeCheck, CloudUpload, Gift, ReceiptText, TriangleAlert } from 'lucide-react';
import { useConsulta } from '../api/contexto';
import { Arqueos } from '../caja/Arqueos';
import { Cajas } from '../caja/Cajas';
import { SegunConsulta } from '../componentes/Estados';
import { Informacion } from '../componentes/Informacion';
import { Pestanas } from '../componentes/Pestanas';
import { TablaPorCursor } from '../componentes/tabla/conexiones';
import { Cifras } from '../componentes/Tarjeta';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { Barras } from '../graficos/Barras';
import { Contador } from '../graficos/Contador';
import { fechaCorta, soles } from '../util/formato';
import { EstadoDeComprobante, ESTADOS, TIPOS, type Comprobante } from './comprobantes';

interface Pasivo {
  saldo_total_cent: number;
  por_antiguedad: { tramo: string; saldo_cent: number; tarjetas: number }[];
}

function Comprobantes() {
  const { local, desde, hasta } = useFiltros();
  return (
    <TablaPorCursor<Comprobante>
      nombre="comprobantes"
      ruta="comprobantes"
      parametros={{ local_id: local, desde, hasta }}
      icono={ReceiptText}
      sinBusqueda="Usa el filtro por estado"
      vacia="Tus boletas, facturas y notas aparecerán aquí"
      filtros={[
        {
          id: 'estado',
          nombre: 'Estado',
          opciones: Object.entries(ESTADOS).map(([valor, { nombre }]) => ({ valor, nombre })),
        },
      ]}
      columnas={[
        { id: 'numero', titulo: 'Número', valor: ({ numero }) => numero },
        { id: 'tipo', titulo: 'Tipo', valor: ({ tipo }) => TIPOS[tipo] },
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

export function Caja() {
  const conTurnos = useSesion().capacidades.has('reporte.operativo');
  return (
    <>
      <Cifras
        cifras={[
          {
            nombre: 'Comprobantes',
            explica: 'Boletas, facturas y notas emitidas en el periodo.',
            destino: '/caja?ver=comprobantes',
            icono: ReceiptText,
          },
          {
            nombre: 'Aceptados por SUNAT',
            explica: 'Comprobantes que SUNAT ya aceptó. El resto está en camino o por atender.',
            destino: '/caja?ver=comprobantes&estado=aceptado',
            icono: BadgeCheck,
          },
          {
            nombre: 'Rechazados',
            explica: 'Necesitan que corrijas un dato. Un rechazo nunca detiene la caja.',
            destino: '/caja?ver=comprobantes&estado=rechazado',
            icono: TriangleAlert,
          },
          {
            nombre: 'Ventas sin subir',
            explica:
              'Ventas guardadas en las cajas por falta de internet. Suben solas cuando vuelve.',
            destino: '/caja?ver=cajas',
            icono: CloudUpload,
          },
        ]}
      />
      <Pestanas
        nombre="Caja y comprobantes"
        pestanas={[
          ...(conTurnos ? [{ id: 'cajas', nombre: 'Cajas', contenido: <Cajas /> }] : []),
          { id: 'comprobantes', nombre: 'Comprobantes', contenido: <Comprobantes /> },
          ...(conTurnos ? [{ id: 'arqueos', nombre: 'Arqueos', contenido: <Arqueos /> }] : []),
          { id: 'regalo', nombre: 'Tarjetas de regalo', contenido: <TarjetasDeRegalo /> },
        ]}
      />
    </>
  );
}
