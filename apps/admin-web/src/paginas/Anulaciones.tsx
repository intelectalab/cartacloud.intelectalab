import {
  ChefHat,
  ListX,
  MessageCircleQuestion,
  PackageX,
  ReceiptText,
  Store,
  Undo2,
  Users,
} from 'lucide-react';
import { useConsulta } from '../api/contexto';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { Pestanas } from '../componentes/Pestanas';
import { TablaCompleta } from '../componentes/tabla/conexiones';
import { Cifras } from '../componentes/Tarjeta';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { Barras } from '../graficos/Barras';
import { porcentaje, soles } from '../util/formato';
import { contar } from './contar';

interface Persona {
  usuario_id: number;
  nombre: string;
  rol: string;
  antes_de_enviar_bp: number;
  despues_de_enviar_bp: number;
  desviacion_bp: number;
}

interface Causas {
  pedidos: number;
  antes_de_enviar: number;
  despues_de_enviar: number;
  errores_de_comanda: number;
  errores_de_comanda_bp: number | null;
  cuentas_anuladas: number;
  merma_de_servicio_cent: number | null;
  ve_costos: boolean;
  causas: {
    causa: string;
    nombre: string;
    antes_de_enviar: number;
    despues_de_enviar: number;
  }[];
}

interface Reporte {
  aviso: string;
  tasa_local_bp: number | null;
  personas: Persona[];
}

function PorPersona({ local }: { local: string }) {
  const { desde, hasta } = useFiltros();
  const consulta = useConsulta<Reporte>('anulaciones', { local_id: local, desde, hasta });
  const reporte = consulta.tipo === 'lista' ? consulta.datos : null;
  return (
    <>
      {reporte && reporte.tasa_local_bp !== null && (
        <p className="cifra-suelta">
          Lo habitual en este local es anular el{' '}
          <strong>{porcentaje(reporte.tasa_local_bp)}</strong> de lo pedido.
        </p>
      )}
      <TablaCompleta<Persona>
        nombre="anulaciones por persona"
        consulta={consulta}
        exportar={{ reporte: 'anulaciones', parametros: { local_id: local, desde, hasta } }}
        filasDe={reporte?.personas ?? []}
        icono={Users}
        vacia="Todavía no hay pedidos en este periodo"
        claveDe={({ usuario_id, rol }) => `${String(usuario_id)}-${rol}`}
        sinDetalle="Esta fila ya muestra todo su detalle"
        columnas={[
          { id: 'nombre', titulo: 'Persona', valor: ({ nombre }) => nombre },
          { id: 'rol', titulo: 'Rol', valor: ({ rol }) => rol },
          {
            id: 'antes',
            titulo: 'Antes de enviar',
            numerica: true,
            valor: ({ antes_de_enviar_bp }) => antes_de_enviar_bp,
            celda: ({ antes_de_enviar_bp }) => porcentaje(antes_de_enviar_bp),
          },
          {
            id: 'despues',
            titulo: 'Después de enviar',
            numerica: true,
            valor: ({ despues_de_enviar_bp }) => despues_de_enviar_bp,
            celda: ({ despues_de_enviar_bp }) => porcentaje(despues_de_enviar_bp),
          },
          {
            id: 'diferencia',
            titulo: 'Diferencia con el local',
            numerica: true,
            valor: ({ desviacion_bp }) => desviacion_bp,
            celda: ({ desviacion_bp }) =>
              `${desviacion_bp > 0 ? '+' : ''}${porcentaje(desviacion_bp)}`,
          },
        ]}
      />
    </>
  );
}

export function Anulaciones() {
  const { local, desde, hasta } = useFiltros();
  const sesion = useSesion();
  const consulta = useConsulta<Causas>('causasDeAnulacion', { local_id: local, desde, hasta });
  const datos = consulta.tipo === 'lista' && consulta.datos.pedidos > 0 ? consulta.datos : null;
  const cuentas = consulta.tipo === 'lista' ? consulta.datos.cuentas_anuladas : null;
  const veFinanzas = sesion.capacidades.has('reporte.financiero');
  const detalle = veFinanzas ? 'personas' : 'causas';
  return (
    <>
      <p className="mensaje" role="note">
        <MessageCircleQuestion size={20} aria-hidden />
        <strong>Una desviación es una pregunta, no una acusación.</strong>
      </p>
      <Cifras
        cifras={[
          {
            nombre: 'Antes de enviar',
            explica: 'Ítems anulados antes de llegar a cocina. No cuestan insumos.',
            destino: `/anulaciones?ver=${detalle}`,
            icono: Undo2,
            valor: contar(datos?.antes_de_enviar),
          },
          {
            nombre: 'Después de enviar',
            explica: 'Ítems anulados cuando cocina ya los tenía. Cada uno necesitó autorización.',
            destino: `/anulaciones?ver=${detalle}`,
            icono: ChefHat,
            valor: contar(datos?.despues_de_enviar),
          },
          ...((datos?.ve_costos ?? veFinanzas)
            ? [
                {
                  nombre: 'Merma de servicio',
                  explica: 'Costo de los platos preparados que se anularon.',
                  destino: '/insumos?ver=mermas',
                  icono: PackageX,
                  valor: contar(datos?.merma_de_servicio_cent, soles),
                },
              ]
            : []),
          {
            nombre: 'Errores de comanda',
            explica:
              typeof datos?.errores_de_comanda_bp === 'number'
                ? `Ítems enviados que se anularon porque se pidieron mal. Son el ${porcentaje(datos.errores_de_comanda_bp)} de lo enviado.`
                : 'Ítems enviados que se anularon porque se pidieron mal.',
            destino: '/anulaciones?ver=causas',
            icono: ListX,
            valor: contar(datos?.errores_de_comanda),
          },
          {
            nombre: 'Cuentas anuladas',
            explica: 'Cuentas ya cobradas que se anularon en este periodo.',
            destino: '/caja?ver=comprobantes',
            icono: ReceiptText,
            valor: contar(cuentas),
          },
        ]}
      />
      <Pestanas
        nombre="Detalle de anulaciones"
        pestanas={[
          ...(veFinanzas
            ? [
                {
                  id: 'personas',
                  nombre: 'Por persona',
                  contenido:
                    local === null ? (
                      <Vacio
                        icono={Store}
                        titulo="Elige un local en la barra de arriba"
                        explica="Cada persona se compara con lo habitual en su propio local."
                      />
                    ) : (
                      <PorPersona local={local} />
                    ),
                },
              ]
            : []),
          {
            id: 'causas',
            nombre: 'Causas',
            contenido: (
              <SegunConsulta
                consulta={consulta}
                icono={ListX}
                espera="Las causas de anulación aparecerán aquí"
              >
                {({ causas }) =>
                  causas.length === 0 ? (
                    <Vacio
                      icono={ListX}
                      titulo="No hubo anulaciones en este periodo"
                      explica="Error de comanda, demora, cambio de opinión, calidad u otra causa."
                    />
                  ) : (
                    <Barras
                      nombre="Causas de anulación"
                      barras={causas.map(({ nombre, antes_de_enviar, despues_de_enviar }) => ({
                        nombre,
                        valor: antes_de_enviar + despues_de_enviar,
                        texto: String(antes_de_enviar + despues_de_enviar),
                        detalle: `${String(antes_de_enviar)} antes de enviar y ${String(despues_de_enviar)} después`,
                      }))}
                    />
                  )
                }
              </SegunConsulta>
            ),
          },
        ]}
      />
    </>
  );
}
