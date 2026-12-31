import {
  ArrowDownUp,
  Ellipsis,
  LayoutGrid,
  LogOut,
  Moon,
  ReceiptText,
  Sun,
  Vault,
} from 'lucide-react';
import { useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Hoja } from '../componentes/Hoja';
import { useTema } from '../estado/aplicacion';
import { useFoto, useLugar, usePersona } from '../estado/contexto';
import type { Destino } from '../operaciones/cuentas';
import logoClaro from '../imagenes/logo-claro.png';
import logoOscuro from '../imagenes/logo-oscuro.png';
import { AbrirTurno } from './AbrirTurno';
import { AvisosFijos } from './Avisos';
import { Cierre } from './Cierre';
import { Conexion } from './Conexion';
import { Estado } from './Estado';
import { MoverCaja } from './MoverCaja';
import { Pedido } from './Pedido';
import { Pedidos } from './Pedidos';
import { Salon } from './Salon';

type Zona = 'salon' | 'pedidos';
type Panel = 'estado' | 'menu' | 'mover' | null;

export function Puesto({ alSalir }: { alSalir: () => void }) {
  const { turno, equipo, carta, cuentas } = useFoto();
  const { local } = useLugar();
  const persona = usePersona();
  const [tema, cambiarTema] = useTema();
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
    if (turno === null) return <AbrirTurno />;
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
        <img className="barra-logo" src={tema === 'claro' ? logoClaro : logoOscuro} alt="" />
        <div className="barra-lugar">
          <strong>{local.nombre}</strong>
          <small>{caja}</small>
        </div>
        {turno !== null && !cerrando && conSalon && (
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
      <main className="contenido">{contenido()}</main>

      {panel === 'estado' && <Estado alCerrar={cerrarPanel} />}
      {panel === 'mover' && <MoverCaja alCerrar={cerrarPanel} />}
      {panel === 'menu' && (
        <Hoja titulo={persona.nombre} alCerrar={cerrarPanel}>
          <div className="menu">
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
