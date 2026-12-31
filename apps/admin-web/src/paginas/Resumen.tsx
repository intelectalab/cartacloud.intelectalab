import {
  ChartColumn,
  CreditCard,
  HandCoins,
  ReceiptText,
  ShoppingBasket,
  Trophy,
  Users,
} from 'lucide-react';
import { useConsulta } from '../api/contexto';
import { Descargar } from '../componentes/Descargar';
import { SegunConsulta, Vacio } from '../componentes/Estados';
import { Cifras, Tarjeta } from '../componentes/Tarjeta';
import { AvisosVigentes, type RespuestaDeAvisos } from '../estructura/AvisosVigentes';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { Anillo } from '../graficos/Anillo';
import { Barras } from '../graficos/Barras';
import { VentaPorHora } from '../graficos/VentaPorHora';
import { numero, porcentaje, soles } from '../util/formato';
import { contar } from './contar';
import { comparadoCon, VentaConCambio } from './VentaConCambio';
import type { ReporteDeFormasDePago, ReporteDeResumen } from './reportes';

const conMeta = (meta: number | null | undefined) =>
  typeof meta === 'number' ? ` Tu meta es ${porcentaje(meta)}.` : '';

const loQueFalta = (sinCosto: number | null | undefined) =>
  typeof sinCosto === 'number' && sinCosto > 0
    ? ` No cuenta ${soles(sinCosto)} de platos vendidos sin costo de receta.`
    : '';

export function Resumen() {
  const sesion = useSesion();
  const { local, desde, hasta } = useFiltros();
  const parametros = { local_id: local, desde, hasta };
  const resumen = useConsulta<ReporteDeResumen>('resumen', parametros);
  const pagos = useConsulta<ReporteDeFormasDePago>('formasDePago', parametros);
  const avisos = useConsulta<RespuestaDeAvisos>('avisos');
  const datos = resumen.tipo === 'lista' ? resumen.datos : null;
  const veCostos = datos?.ve_costos ?? sesion.capacidades.has('reporte.financiero');
  return (
    <>
      <Cifras
        cifras={[
          {
            nombre: 'Venta neta',
            explica: `Lo vendido sin IGV, recargo al consumo, propina, bolsas, envío ni venta de tarjetas de regalo.${datos ? ` ${comparadoCon(datos.anterior)}` : ''}`,
            destino: '/ventas',
            icono: HandCoins,
            valor: datos && (
              <VentaConCambio venta={datos.venta_neta_cent} anterior={datos.anterior} />
            ),
          },
          {
            nombre: 'Cuentas',
            explica: 'Cuentas cobradas en el periodo.',
            destino: '/ventas?ver=dias',
            icono: ReceiptText,
            valor: contar(datos?.cuentas),
          },
          ...(veCostos
            ? [
                {
                  nombre: 'Costo de insumos',
                  explica: `Parte de la venta neta que se fue en insumos.${conMeta(datos?.meta_insumos_bp)}${loQueFalta(datos?.venta_sin_costo_cent)}`,
                  destino: '/insumos',
                  icono: ShoppingBasket,
                  valor: contar(datos?.costo_insumos_bp, porcentaje),
                },
                {
                  nombre: 'Costo laboral',
                  explica: `Parte de la venta neta que se fue en horas de personal. Aparece cuando todos los que marcaron tienen su costo por hora.${conMeta(datos?.meta_laboral_bp)}`,
                  destino: '/personal',
                  icono: Users,
                  valor: contar(datos?.costo_laboral_bp, porcentaje),
                },
              ]
            : []),
          {
            nombre: 'Cajas abiertas',
            explica: 'Cajas con un turno sin cerrar en este momento.',
            destino: '/caja?ver=cajas',
            icono: CreditCard,
            valor: contar(datos?.cajas_abiertas),
          },
        ]}
      />
      <div className="bloques">
        <Tarjeta
          titulo="Venta por hora"
          explica="Venta neta de cada hora. La hora más fuerte aparece destacada."
        >
          <SegunConsulta
            consulta={resumen}
            icono={ChartColumn}
            espera="Tus horas más fuertes aparecerán aquí"
          >
            {({ por_hora }) =>
              por_hora.length === 0 ? (
                <Vacio icono={ChartColumn} titulo="Todavía no hay ventas en este periodo" />
              ) : (
                <VentaPorHora horas={por_hora} />
              )
            }
          </SegunConsulta>
        </Tarjeta>
        <Tarjeta
          titulo="Lo que necesita tu atención"
          explica="Insumos por agotarse, comprobantes rechazados y cajas que quedaron abiertas."
        >
          <AvisosVigentes consulta={avisos} local={local} />
        </Tarjeta>
        {veCostos && (
          <Tarjeta
            titulo="Lo que más aporta"
            explica="Platos ordenados por el dinero que dejan después de pagar sus insumos."
          >
            <SegunConsulta
              consulta={resumen}
              icono={Trophy}
              espera="Tus platos más rentables aparecerán aquí"
            >
              {({ platos }) =>
                platos === null || platos.length === 0 ? (
                  <Vacio
                    icono={Trophy}
                    titulo="Aún no hay platos para comparar"
                    explica="Aparecen los platos vendidos que tienen receta con costo."
                  />
                ) : (
                  <Barras
                    nombre="Platos que más aportan"
                    barras={platos.map(({ nombre, contribucion_cent, unidades_mil }) => ({
                      nombre,
                      valor: contribucion_cent,
                      texto: soles(contribucion_cent),
                      detalle: `${numero(unidades_mil)} unidades`,
                    }))}
                  />
                )
              }
            </SegunConsulta>
          </Tarjeta>
        )}
        <Tarjeta
          titulo="Formas de pago"
          explica="Lo cobrado en efectivo, tarjeta, Yape, Plin y otros medios."
          accion={<Descargar reporte="formas_pago" parametros={parametros} />}
        >
          <SegunConsulta
            consulta={pagos}
            icono={CreditCard}
            espera="Tus cobros por medio de pago aparecerán aquí"
          >
            {({ datos: medios, propina_cent, cortesia_cent }) =>
              !medios.some(({ importe_cent }) => importe_cent > 0) ? (
                <Vacio icono={CreditCard} titulo="Todavía no hay cobros en este periodo" />
              ) : (
                <>
                  <Anillo
                    nombre="Formas de pago"
                    centro="Cobrado"
                    formato={soles}
                    partes={medios.map(({ nombre, importe_cent }) => ({
                      nombre,
                      valor: importe_cent,
                    }))}
                  />
                  {(propina_cent > 0 || cortesia_cent > 0) && (
                    <p className="pie-de-grafico">
                      {propina_cent > 0 && `Incluye ${soles(propina_cent)} de propinas. `}
                      {cortesia_cent > 0 && `Cortesías, aparte: ${soles(cortesia_cent)}.`}
                    </p>
                  )}
                </>
              )
            }
          </SegunConsulta>
        </Tarjeta>
      </div>
    </>
  );
}
