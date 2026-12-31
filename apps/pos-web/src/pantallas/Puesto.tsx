import {
  ArrowDownUp,
  CircleOff,
  Ellipsis,
  Gift,
  LayoutGrid,
  LogOut,
  Moon,
  PackageOpen,
  ReceiptText,
  ScrollText,
  Server,
  Sun,
  Vault,
} from 'lucide-react';
import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Hoja } from '../componentes/Hoja';
import { useMarca, useTema } from '../estado/aplicacion';
import { useFoto, useHacer, useLugar, useNodo, usePersona } from '../estado/contexto';
import { abrirCajon } from '../operaciones/impresion';
import type { Destino } from '../operaciones/cuentas';
import { AbrirTurno } from './AbrirTurno';
import { Agotados } from './Agotados';
import { Autorizar } from './Autorizar';
import { AvisosFijos } from './Avisos';
import { AvisosDelNodo } from './AvisosDelNodo';
import { Cierre } from './Cierre';
import { Conexion } from './Conexion';
import { Estado } from './Estado';
import { MoverCaja } from './MoverCaja';
import { Pedido } from './Pedido';
import { Pedidos } from './Pedidos';
import { ProgramaDelLocal } from './ProgramaDelLocal';
import { Salon } from './Salon';
import { VenderTarjeta } from './VenderTarjeta';
import { VentasCobradas } from './VentasCobradas';

type Zona = 'salon' | 'pedidos';
type Panel =
  'estado' | 'menu' | 'mover' | 'agotados' | 'ventas' | 'nodo' | 'cajon' | 'tarjeta' | null;

export function Puesto({ alSalir }: { alSalir: () => void }) {
  const { turno, equipo, carta, cuentas } = useFoto();
  const { local } = useLugar();
  const persona = usePersona();
  const { conexion } = useNodo();
  const { hacer } = useHacer();
  const conCaja = equipo?.cajaId != null;
  const [tema, cambiarTema] = useTema();
  const marca = useMarca();
  const logo = tema === 'claro' ? marca.logoClaro : marca.logoOscuro;
  const conSalon = equipo?.modo !== 'mostrador' && !local.modoMostrador;
  const [zona, setZona] = useState<Zona>(conSalon ? 'salon' : 'pedidos');
  const [destino, setDestino] = useState<Destino | null>(null);
  const [panel, setPanel] = useState<Panel>(null);
  const [cerrando, setCerrando] = useState(false);
  const cerrarPanel = () => {
    setPanel(null);
  };
  const caja = carta.caja.find(({ id }) => id === equipo?.cajaId)?.nombre;
  const pedidosAbiertos = cuentas.filter(({ mesaId }) => mesaId === null).length;

  const contenido = () => {
    if (cerrando) {
      return (
        <Cierre
          alTerminar={() => {
            setCerrando(false);
          }}
        />
      );
    }
    if (turno === null && conCaja) return <AbrirTurno />;
    if (destino !== null) {
      return (
        <Pedido
          destino={destino}
          alCambiarDestino={setDestino}
          alVolver={() => {
            setDestino(null);
          }}
        />
      );
    }
    return zona === 'salon' ? <Salon alAbrir={setDestino} /> : <Pedidos alAbrir={setDestino} />;
  };

  return (
    <div className="puesto">
      <header className="barra">
        <img className="barra-logo" src={logo} alt="" />
        <div className="barra-lugar">
          <strong>{local.nombre}</strong>
          <small>{caja ?? equipo?.nombre}</small>
        </div>
        {(turno !== null || !conCaja) && !cerrando && conSalon && (
          <nav className="segmentos" aria-label="Zonas de venta">
            <button
              type="button"
              aria-pressed={zona === 'salon'}
              onClick={() => {
                setZona('salon');
                setDestino(null);
              }}
            >
              <LayoutGrid size={18} aria-hidden />
              <span>Salón</span>
            </button>
            <button
              type="button"
              aria-pressed={zona === 'pedidos'}
              onClick={() => {
                setZona('pedidos');
                setDestino(null);
              }}
            >
              <ReceiptText size={18} aria-hidden />
              <span>Pedidos</span>
              {pedidosAbiertos > 0 && <b>{pedidosAbiertos}</b>}
            </button>
          </nav>
        )}
        <div className="barra-lado">
          <Conexion
            alAbrir={() => {
              setPanel('estado');
            }}
          />
          <Boton
            icono={Ellipsis}
            nombre="Más opciones"
            variante="tenue"
            onClick={() => {
              setPanel('menu');
            }}
          />
        </div>
      </header>
      <AvisosFijos />
      <AvisosDelNodo
        alConectar={() => {
          setPanel('nodo');
        }}
      />
      <main className="contenido">{contenido()}</main>

      {panel === 'estado' && <Estado alCerrar={cerrarPanel} />}
      {panel === 'mover' && <MoverCaja alCerrar={cerrarPanel} />}
      {panel === 'agotados' && <Agotados alCerrar={cerrarPanel} />}
      {panel === 'ventas' && <VentasCobradas alCerrar={cerrarPanel} />}
      {panel === 'tarjeta' && <VenderTarjeta alCerrar={cerrarPanel} />}
      {panel === 'nodo' && <ProgramaDelLocal alCerrar={cerrarPanel} />}
      {panel === 'cajon' && equipo && (
        <Autorizar
          titulo="Autorizar la apertura del cajón"
          capacidad="cajon.abrir_sin_venta"
          objetoTipo="dispositivo"
          objetoId={equipo.dispositivoId}
          alAutorizar={(autorizacion) => {
            cerrarPanel();
            void hacer((puesto) =>
              abrirCajon(puesto, persona.id, {
                dispositivoId: equipo.dispositivoId,
                autorizacion,
              }),
            );
          }}
          alCerrar={cerrarPanel}
        />
      )}
      {panel === 'menu' && (
        <Hoja titulo={persona.nombre} alCerrar={cerrarPanel}>
          <div className="menu">
            {persona.capacidades.includes('agotado.marcar') && (
              <Boton
                icono={CircleOff}
                onClick={() => {
                  setPanel('agotados');
                }}
              >
                Platos agotados
              </Boton>
            )}
            {conCaja && persona.capacidades.includes('venta.cobrar') && (
              <Boton
                icono={ScrollText}
                onClick={() => {
                  setPanel('ventas');
                }}
              >
                Ventas cobradas
              </Boton>
            )}
            {turno !== null && !cerrando && persona.capacidades.includes('caja.movimiento') && (
              <Boton
                icono={ArrowDownUp}
                onClick={() => {
                  setPanel('mover');
                }}
              >
                Ingreso o salida de efectivo
              </Boton>
            )}
            {turno !== null && !cerrando && persona.capacidades.includes('caja.movimiento') && (
              <Boton
                icono={Gift}
                onClick={() => {
                  setPanel('tarjeta');
                }}
              >
                Vender tarjeta de regalo
              </Boton>
            )}
            {turno !== null && !cerrando && persona.capacidades.includes('turno.cerrar') && (
              <Boton
                icono={Vault}
                onClick={() => {
                  cerrarPanel();
                  setDestino(null);
                  setCerrando(true);
                }}
              >
                Cerrar turno
              </Boton>
            )}
            {conCaja && conexion === 'conectado' && (
              <Boton
                icono={PackageOpen}
                onClick={() => {
                  if (!persona.capacidades.includes('cajon.abrir_sin_venta')) {
                    setPanel('cajon');
                    return;
                  }
                  cerrarPanel();
                  void hacer((puesto) =>
                    abrirCajon(puesto, persona.id, { dispositivoId: equipo.dispositivoId }),
                  );
                }}
              >
                Abrir el cajón
              </Boton>
            )}
            <Boton
              icono={Server}
              onClick={() => {
                setPanel('nodo');
              }}
            >
              Programa del local
            </Boton>
            <Boton icono={tema === 'claro' ? Moon : Sun} onClick={cambiarTema}>
              {tema === 'claro' ? 'Tema oscuro' : 'Tema claro'}
            </Boton>
            <Boton icono={LogOut} onClick={alSalir}>
              Cambiar de persona
            </Boton>
          </div>
        </Hoja>
      )}
    </div>
  );
}
