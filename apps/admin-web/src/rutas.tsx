import { Compass } from 'lucide-react';
import { isRouteErrorResponse, Link, useRouteError, type RouteObject } from 'react-router';
import { CrearContrasena } from './acceso/CrearContrasena';
import { MiCuenta } from './acceso/MiCuenta';
import { Puerta } from './acceso/Puerta';
import { Ingresar } from './acceso/SinSesion';
import { DetalleDeFranquicia } from './cadena/DetalleDeFranquicia';
import { DetalleDeIncidencia } from './cadena/DetalleDeIncidencia';
import { DetalleDeListaLlenada } from './cadena/DetalleDeListaLlenada';
import { DetalleDeLote } from './cadena/DetalleDeLote';
import { DetalleDePedidoCentral } from './cadena/DetalleDePedidoCentral';
import { DetalleDePlantilla } from './cadena/DetalleDePlantilla';
import { DetalleDeRegalia } from './cadena/DetalleDeRegalia';
import { DetalleDeTurno } from './caja/DetalleDeTurno';
import { CodigosParaImprimir } from './canales/CodigosQr';
import { DetalleDePedido } from './canales/DetalleDePedido';
import { DetalleDeEspera } from './canales/FilaDeEspera';
import { DetalleDeReserva } from './canales/Reservas';
import { DetalleDeCombo } from './carta/DetalleDeCombo';
import { DetalleDeGrupo } from './carta/DetalleDeGrupo';
import { DetalleDeLista } from './carta/DetalleDeLista';
import { DetalleDePlato } from './carta/DetalleDePlato';
import { DetalleDePromocion } from './carta/DetalleDePromocion';
import { DetalleDeCliente } from './clientes/DetalleDeCliente';
import { DetalleDeTarjeta } from './clientes/DetalleDeTarjeta';
import { HojaDeComprobante } from './comprobantes/HojaDeComprobante';
import { DetalleDeCuenta } from './compras/DetalleDeCuenta';
import { DetalleDeOrden } from './compras/DetalleDeOrden';
import { Vacio } from './componentes/Estados';
import { PantallaCaida } from './componentes/PantallaCaida';
import { DetalleDeEquipo } from './equipos/DetalleDeEquipo';
import { DetalleDeNodo } from './nodo/DetalleDeNodo';
import { Volver } from './estructura/Volver';
import { DetalleDeCotizacion } from './eventos/DetalleDeCotizacion';
import { DocumentoDeCotizacion } from './eventos/DocumentoDeCotizacion';
import { DetalleDeCompra } from './insumos/DetalleDeCompra';
import { DetalleDeConteo } from './insumos/DetalleDeConteo';
import { DetalleDeInsumo } from './insumos/DetalleDeInsumo';
import { Anulaciones } from './paginas/Anulaciones';
import { Autoayuda } from './paginas/Autoayuda';
import { Caja } from './paginas/Caja';
import { Canales } from './paginas/Canales';
import { Carta } from './paginas/Carta';
import { Clientes } from './paginas/Clientes';
import { ComprasYPagos } from './paginas/ComprasYPagos';
import { Configuracion } from './paginas/Configuracion';
import { DetalleDeComprobante } from './paginas/DetalleDeComprobante';
import { Eventos } from './paginas/Eventos';
import { Impacto } from './paginas/Impacto';
import { Insumos } from './paginas/Insumos';
import { Personal } from './paginas/Personal';
import { Personalizacion } from './paginas/Personalizacion';
import { Red } from './paginas/Red';
import { Resumen } from './paginas/Resumen';
import { Revisiones } from './paginas/Revisiones';
import { Pronostico } from './paginas/Pronostico';
import { Ventas } from './paginas/Ventas';
import { DetalleDeReparto } from './personal/DetalleDeReparto';
import { DetalleDePersona } from './personas/DetalleDePersona';
import { DetalleDeRol } from './personas/DetalleDeRol';
import { DetalleDeRecurso } from './recursos/DetalleDeRecurso';
import { RECURSOS, type NombreDeRecurso } from './recursos/recursos';
import { DetalleDeRevision } from './revisiones/DetalleDeRevision';

function NoEncontrada() {
  return (
    <section className="tarjeta">
      <Vacio
        icono={Compass}
        titulo="No encontramos esta página"
        accion={
          <Link className="boton boton-principal" to="/">
            Ir al Resumen
          </Link>
        }
      >
        Revisa la dirección o vuelve al inicio.
      </Vacio>
    </section>
  );
}

function Falla() {
  const error = useRouteError();
  if (isRouteErrorResponse(error) && error.status === 404) return <NoEncontrada />;
  return <PantallaCaida />;
}

const DETALLES: { recurso: NombreDeRecurso; volver: string; nombre: string }[] = [
  { recurso: 'categorias', volver: '/carta/categorias', nombre: 'Categorías' },
  { recurso: 'sugerencias', volver: '/carta/sugerencias', nombre: 'Sugerencias' },
  { recurso: 'proveedores', volver: '/compras?ver=proveedores', nombre: 'Proveedores' },
  { recurso: 'locales', volver: '/configuracion/locales', nombre: 'Locales' },
  { recurso: 'cajas', volver: '/configuracion/cajas', nombre: 'Cajas' },
  { recurso: 'areas', volver: '/configuracion/cocina?ver=areas', nombre: 'Áreas' },
  { recurso: 'impresoras', volver: '/configuracion/cocina?ver=impresoras', nombre: 'Impresoras' },
  {
    recurso: 'zonas',
    volver: '/configuracion/zonas-reparto',
    nombre: 'Zonas de reparto',
  },
  { recurso: 'ambientes', volver: '/configuracion/salon?ver=ambientes', nombre: 'Ambientes' },
  { recurso: 'mesas', volver: '/configuracion/salon?ver=mesas', nombre: 'Mesas' },
];

const rutaDeDetalle = ({ recurso, volver, nombre }: (typeof DETALLES)[number]): RouteObject => ({
  path: `${RECURSOS[recurso].base}/:id`,
  element: (
    <Volver destino={volver} nombre={nombre}>
      <DetalleDeRecurso key={recurso} recurso={recurso} />
    </Volver>
  ),
});

export const RUTAS_DEL_PANEL: RouteObject[] = [
  { path: '/crear-contrasena', element: <CrearContrasena /> },
  { path: '/ingresar', element: <Ingresar /> },
  {
    path: '/',
    element: <Puerta />,
    children: [
      {
        errorElement: <Falla />,
        children: [
          { index: true, element: <Resumen /> },
          { path: 'ventas', element: <Ventas /> },
          { path: 'pronostico', element: <Pronostico /> },
          { path: 'caja', element: <Caja /> },
          {
            path: 'caja/comprobantes/:id',
            element: (
              <Volver destino="/caja?ver=comprobantes" nombre="Comprobantes">
                <DetalleDeComprobante />
              </Volver>
            ),
          },
          { path: 'caja/comprobantes/:id/hoja', element: <HojaDeComprobante /> },
          {
            path: 'caja/turnos/:id',
            element: (
              <Volver destino="/caja?ver=arqueos" nombre="Arqueos">
                <DetalleDeTurno />
              </Volver>
            ),
          },
          ...(['propinas', 'recargos'] as const).map((tipo) => ({
            path: `personal/${tipo}/:id`,
            element: (
              <Volver destino={`/personal?ver=reparto&reparto=${tipo}`} nombre="Reparto">
                <DetalleDeReparto key={tipo} tipo={tipo} />
              </Volver>
            ),
          })),
          { path: 'anulaciones', element: <Anulaciones /> },
          { path: 'por-revisar', element: <Revisiones /> },
          {
            path: 'por-revisar/:id',
            element: (
              <Volver destino="/por-revisar" nombre="Por revisar">
                <DetalleDeRevision />
              </Volver>
            ),
          },
          { path: 'carta/:seccion?', element: <Carta /> },
          {
            path: 'carta/platos/:id',
            element: (
              <Volver destino="/carta/platos" nombre="Platos">
                <DetalleDePlato />
              </Volver>
            ),
          },
          {
            path: 'carta/opciones/:id',
            element: (
              <Volver destino="/carta/opciones" nombre="Opciones">
                <DetalleDeGrupo />
              </Volver>
            ),
          },
          {
            path: 'carta/precios/:id',
            element: (
              <Volver destino="/carta/precios" nombre="Listas de precios">
                <DetalleDeLista />
              </Volver>
            ),
          },
          {
            path: 'carta/combos/:id',
            element: (
              <Volver destino="/carta/combos" nombre="Combos">
                <DetalleDeCombo />
              </Volver>
            ),
          },
          {
            path: 'carta/promociones/:id',
            element: (
              <Volver destino="/carta/promociones" nombre="Promociones">
                <DetalleDePromocion />
              </Volver>
            ),
          },
          { path: 'insumos', element: <Insumos /> },
          {
            path: 'insumos/lista/:id',
            element: (
              <Volver destino="/insumos?ver=insumos" nombre="Insumos">
                <DetalleDeInsumo />
              </Volver>
            ),
          },
          {
            path: 'insumos/conteos/:id',
            element: (
              <Volver destino="/insumos?ver=conteos" nombre="Conteos">
                <DetalleDeConteo />
              </Volver>
            ),
          },
          { path: 'compras', element: <ComprasYPagos /> },
          {
            path: 'compras/ordenes/:id',
            element: (
              <Volver destino="/compras?ver=ordenes" nombre="Órdenes">
                <DetalleDeOrden />
              </Volver>
            ),
          },
          {
            path: 'compras/recibidas/:id',
            element: (
              <Volver destino="/compras?ver=recibidas" nombre="Recibidas">
                <DetalleDeCompra />
              </Volver>
            ),
          },
          {
            path: 'compras/cuentas/:id',
            element: (
              <Volver destino="/compras?ver=pagar" nombre="Por pagar">
                <DetalleDeCuenta />
              </Volver>
            ),
          },
          { path: 'personal', element: <Personal /> },
          { path: 'canales', element: <Canales /> },
          {
            path: 'canales/pedidos/:id',
            element: (
              <Volver destino="/canales?ver=pedidos" nombre="Pedidos">
                <DetalleDePedido />
              </Volver>
            ),
          },
          {
            path: 'canales/reservas/:id',
            element: (
              <Volver destino="/canales?ver=reservas" nombre="Reservas">
                <DetalleDeReserva />
              </Volver>
            ),
          },
          {
            path: 'canales/fila/:id',
            element: (
              <Volver destino="/canales?ver=fila" nombre="Fila">
                <DetalleDeEspera />
              </Volver>
            ),
          },
          { path: 'configuracion/codigos-qr/imprimir', element: <CodigosParaImprimir /> },
          { path: 'eventos', element: <Eventos /> },
          {
            path: 'eventos/cotizaciones/:id',
            element: (
              <Volver destino="/eventos?ver=cotizaciones" nombre="Cotizaciones">
                <DetalleDeCotizacion />
              </Volver>
            ),
          },
          { path: 'eventos/cotizaciones/:id/documento', element: <DocumentoDeCotizacion /> },
          { path: 'clientes', element: <Clientes /> },
          {
            path: 'clientes/:id',
            element: (
              <Volver destino="/clientes?ver=clientes" nombre="Clientes">
                <DetalleDeCliente />
              </Volver>
            ),
          },
          {
            path: 'clientes/tarjetas/:id',
            element: (
              <Volver destino="/clientes?ver=tarjetas" nombre="Tarjetas de regalo">
                <DetalleDeTarjeta />
              </Volver>
            ),
          },
          { path: 'red', element: <Red /> },
          {
            path: 'personal/listas/:id',
            element: (
              <Volver destino="/personal?ver=listas&de=listas" nombre="Listas de control">
                <DetalleDeListaLlenada />
              </Volver>
            ),
          },
          {
            path: 'personal/incidencias/:id',
            element: (
              <Volver destino="/personal?ver=listas&de=incidencias" nombre="Incidencias">
                <DetalleDeIncidencia />
              </Volver>
            ),
          },
          {
            path: 'configuracion/listas-control/:id',
            element: (
              <Volver destino="/configuracion/listas-control" nombre="Listas de control">
                <DetalleDePlantilla />
              </Volver>
            ),
          },
          {
            path: 'insumos/pedidos/:id',
            element: (
              <Volver destino="/insumos?ver=central" nombre="Cocina central">
                <DetalleDePedidoCentral />
              </Volver>
            ),
          },
          {
            path: 'red/pedidos/:id',
            element: (
              <Volver destino="/red?ver=central&de=pedidos" nombre="Pedidos">
                <DetalleDePedidoCentral />
              </Volver>
            ),
          },
          {
            path: 'red/lotes/:id',
            element: (
              <Volver destino="/red?ver=central" nombre="Lotes">
                <DetalleDeLote />
              </Volver>
            ),
          },
          {
            path: 'red/franquicias/:id',
            element: (
              <Volver destino="/red?ver=franquicias" nombre="Franquicias">
                <DetalleDeFranquicia />
              </Volver>
            ),
          },
          {
            path: 'red/regalias/:id',
            element: (
              <Volver destino="/red?ver=franquicias&de=regalias" nombre="Regalías">
                <DetalleDeRegalia />
              </Volver>
            ),
          },
          { path: 'impacto', element: <Impacto /> },
          { path: 'configuracion/:seccion?', element: <Configuracion /> },
          { path: 'personalizacion/:seccion?', element: <Personalizacion /> },
          { path: 'autoayuda', element: <Autoayuda /> },
          { path: 'cuenta', element: <MiCuenta /> },
          {
            path: 'configuracion/usuarios/:id',
            element: (
              <Volver destino="/configuracion/usuarios" nombre="Personas">
                <DetalleDePersona />
              </Volver>
            ),
          },
          {
            path: 'configuracion/roles/:id',
            element: (
              <Volver destino="/configuracion/roles" nombre="Roles">
                <DetalleDeRol />
              </Volver>
            ),
          },
          {
            path: 'configuracion/equipos/:id',
            element: (
              <Volver destino="/configuracion/equipos" nombre="Equipos">
                <DetalleDeEquipo />
              </Volver>
            ),
          },
          {
            path: 'configuracion/programa-local/:id',
            element: (
              <Volver destino="/configuracion/programa-local" nombre="Programa del local">
                <DetalleDeNodo />
              </Volver>
            ),
          },
          ...DETALLES.map(rutaDeDetalle),
          { path: '*', element: <NoEncontrada /> },
        ],
      },
    ],
  },
];
