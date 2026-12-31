import { Compass } from 'lucide-react';
import { isRouteErrorResponse, Link, useRouteError, type RouteObject } from 'react-router';
import { CrearContrasena } from './acceso/CrearContrasena';
import { MiCuenta } from './acceso/MiCuenta';
import { Puerta } from './acceso/Puerta';
import { DetalleDeTurno } from './caja/DetalleDeTurno';
import { DetalleDeGrupo } from './carta/DetalleDeGrupo';
import { DetalleDeLista } from './carta/DetalleDeLista';
import { DetalleDePlato } from './carta/DetalleDePlato';
import { DetalleDeCliente } from './clientes/DetalleDeCliente';
import { DetalleDeTarjeta } from './clientes/DetalleDeTarjeta';
import { Vacio } from './componentes/Estados';
import { PantallaCaida } from './componentes/PantallaCaida';
import { DetalleDeEquipo } from './equipos/DetalleDeEquipo';
import { Volver } from './estructura/Volver';
import { DetalleDeCotizacion } from './eventos/DetalleDeCotizacion';
import { DocumentoDeCotizacion } from './eventos/DocumentoDeCotizacion';
import { DetalleDeCompra } from './insumos/DetalleDeCompra';
import { DetalleDeConteo } from './insumos/DetalleDeConteo';
import { DetalleDeInsumo } from './insumos/DetalleDeInsumo';
import { Anulaciones } from './paginas/Anulaciones';
import { Autoayuda } from './paginas/Autoayuda';
import { Caja } from './paginas/Caja';
import { Carta } from './paginas/Carta';
import { Clientes } from './paginas/Clientes';
import { Configuracion } from './paginas/Configuracion';
import { DetalleDeComprobante } from './paginas/DetalleDeComprobante';
import { Eventos } from './paginas/Eventos';
import { Impacto } from './paginas/Impacto';
import { Insumos } from './paginas/Insumos';
import { Personal } from './paginas/Personal';
import { Personalizacion } from './paginas/Personalizacion';
import { Red } from './paginas/Red';
import { Resumen } from './paginas/Resumen';
import { Ventas } from './paginas/Ventas';
import { DetalleDeReparto } from './personal/DetalleDeReparto';
import { DetalleDePersona } from './personas/DetalleDePersona';
import { DetalleDeRol } from './personas/DetalleDeRol';
import { DetalleDeRecurso } from './recursos/DetalleDeRecurso';
import { RECURSOS, type NombreDeRecurso } from './recursos/recursos';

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
  { recurso: 'proveedores', volver: '/insumos?ver=proveedores', nombre: 'Proveedores' },
  { recurso: 'locales', volver: '/configuracion/locales', nombre: 'Locales' },
  { recurso: 'cajas', volver: '/configuracion/cajas', nombre: 'Cajas' },
  { recurso: 'areas', volver: '/configuracion/cocina?ver=areas', nombre: 'Áreas' },
  { recurso: 'impresoras', volver: '/configuracion/cocina?ver=impresoras', nombre: 'Impresoras' },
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
  {
    path: '/',
    element: <Puerta />,
    children: [
      {
        errorElement: <Falla />,
        children: [
          { index: true, element: <Resumen /> },
          { path: 'ventas', element: <Ventas /> },
          { path: 'caja', element: <Caja /> },
          {
            path: 'caja/comprobantes/:id',
            element: (
              <Volver destino="/caja?ver=comprobantes" nombre="Comprobantes">
                <DetalleDeComprobante />
              </Volver>
            ),
          },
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
            path: 'insumos/compras/:id',
            element: (
              <Volver destino="/insumos?ver=compras" nombre="Compras">
                <DetalleDeCompra />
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
          { path: 'personal', element: <Personal /> },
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
              <Volver destino="/configuracion/equipos" nombre="Equipos de caja">
                <DetalleDeEquipo />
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
