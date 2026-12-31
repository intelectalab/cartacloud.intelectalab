import { clases } from '@panel/util/clases';
import { hoyEnLima } from '@panel/util/fechas';
import { soles } from '@panel/util/formato';
import { Bike, CalendarDays, ListOrdered, ReceiptText, ShoppingBag, Users } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router';
import { useLectura, type Creado } from '../api';
import { pedidosEnviados, recordarPedido } from '../enviados';
import { agregar, conPlatos, consumoDe, leerGuardado, type Linea } from '../pedido';
import { Espera } from '../piezas/Espera';
import { HojaDelPedido } from '../piezas/HojaDelPedido';
import { HojaDePlato } from '../piezas/HojaDePlato';
import { Marco } from '../piezas/Marco';
import { Placa } from '../piezas/Placa';
import type { Canal, Carta, Plato, Portal } from '../tipos';

const CADA_MINUTO = 60_000;
const SIN_USO_MS = 120_000;
const VER_CODIGO_MS = 25_000;

const precioVisible = (plato: Plato, variantes: readonly Plato[]): string => {
  const precios = [plato, ...variantes].flatMap(({ precio_cent }) => precio_cent ?? []);
  const menor = soles(Math.min(...precios));
  return precios.length > 1 ? `Desde ${menor}` : menor;
};

function Platos({ carta, alElegir }: { carta: Carta; alElegir: (plato: Plato) => void }) {
  const raices = carta.platos.filter(({ variante_de_id }) => variante_de_id === null);
  if (raices.length === 0) {
    return <p className="vacio">Por ahora no hay platos disponibles. Consulta con el personal.</p>;
  }
  return (
    <>
      <nav className="categorias" aria-label="Categorías">
        {carta.categorias.map(({ id, nombre }) => (
          <a key={id} href={`#categoria-${String(id)}`}>
            {nombre}
          </a>
        ))}
      </nav>
      {carta.categorias.map(({ id, nombre }) => (
        <section key={id} id={`categoria-${String(id)}`} className="categoria">
          <h2>{nombre}</h2>
          <ul>
            {raices
              .filter(({ categoria_id }) => categoria_id === id)
              .map((plato) => (
                <li key={plato.id}>
                  <button
                    type="button"
                    className="plato"
                    onClick={() => {
                      alElegir(plato);
                    }}
                  >
                    <span className="plato-texto">
                      <strong>{plato.nombre}</strong>
                      {plato.descripcion !== null && <span>{plato.descripcion}</span>}
                      {plato.alergenos !== null && plato.alergenos.length > 0 && (
                        <small>Contiene {plato.alergenos.join(', ').toLowerCase()}</small>
                      )}
                    </span>
                    <span className="plato-precio">
                      {precioVisible(
                        plato,
                        carta.platos.filter(({ variante_de_id }) => variante_de_id === plato.id),
                      )}
                    </span>
                    {plato.foto_url !== null && <img src={plato.foto_url} alt="" loading="lazy" />}
                  </button>
                </li>
              ))}
          </ul>
        </section>
      ))}
    </>
  );
}

function CodigoDelAutopedido({ codigo, alSeguir }: { codigo: string; alSeguir: () => void }) {
  useEffect(() => {
    const espera = setTimeout(alSeguir, VER_CODIGO_MS);
    return () => {
      clearTimeout(espera);
    };
  }, [alSeguir]);
  return (
    <main className="aviso-grande">
      <Placa rotulo="Tu pedido" valor={codigo} />
      <h2>Paga en caja con este número</h2>
      <p>Lo preparamos apenas pagues. Mira la pantalla para saber cuándo recogerlo.</p>
      <button type="button" className="accion" onClick={alSeguir}>
        Hacer otro pedido
      </button>
    </main>
  );
}

function Atajos({ codigo, portal, canal }: { codigo: string; portal: Portal; canal?: Canal }) {
  const recibe = portal.recibe_pedidos;
  const enlaces = [
    {
      si: portal.canales.includes('para_llevar') && recibe,
      a: `/c/${codigo}?pedir=para_llevar`,
      nombre: 'Para llevar',
      Icono: ShoppingBag,
      actual: canal === 'para_llevar',
    },
    {
      si: portal.canales.includes('delivery') && recibe && portal.zonas.length > 0,
      a: `/c/${codigo}?pedir=delivery`,
      nombre: 'Delivery',
      Icono: Bike,
      actual: canal === 'delivery',
    },
    { si: portal.reservas, a: `/c/${codigo}/reservar`, nombre: 'Reservar', Icono: CalendarDays },
    { si: portal.fila, a: `/c/${codigo}/fila`, nombre: 'Hacer fila', Icono: Users },
  ].filter(({ si }) => si);
  if (enlaces.length === 0) return null;
  return (
    <nav className="atajos" aria-label="Qué quieres hacer">
      {enlaces.map(({ a, nombre, Icono, actual }) => (
        <Link
          key={nombre}
          to={actual ? `/c/${codigo}` : a}
          aria-current={actual ? 'true' : undefined}
          className={clases('atajo', actual && 'elegida')}
        >
          <Icono size={20} aria-hidden />
          {nombre}
        </Link>
      ))}
    </nav>
  );
}

function useSinUso(activo: boolean, alPasar: () => void) {
  useEffect(() => {
    if (!activo) return;
    let espera = setTimeout(alPasar, SIN_USO_MS);
    const usar = () => {
      clearTimeout(espera);
      espera = setTimeout(alPasar, SIN_USO_MS);
    };
    const gestos = ['pointerdown', 'keydown', 'scroll'];
    gestos.forEach((gesto) => {
      window.addEventListener(gesto, usar, true);
    });
    return () => {
      clearTimeout(espera);
      gestos.forEach((gesto) => {
        window.removeEventListener(gesto, usar, true);
      });
    };
  }, [activo, alPasar]);
}

function Pedir({
  codigo,
  canal,
  portal,
  alReiniciar,
}: {
  codigo: string;
  canal: Canal | undefined;
  portal: Portal;
  alReiniciar: () => void;
}) {
  const ir = useNavigate();
  const consulta = canal === 'para_llevar' || canal === 'delivery' ? `?canal=${canal}` : '';
  const {
    datos: carta,
    problema,
    volver,
  } = useLectura<Carta>(`/enlaces/${codigo}/carta${consulta}`, CADA_MINUTO);
  const clave = `carta.pedido.${codigo}.${canal ?? ''}`;
  const [lineas, setLineas] = useState<Linea[]>(() => leerGuardado(clave));
  const [plato, setPlato] = useState<Plato | null>(null);
  const [revisa, setRevisa] = useState(false);
  const [codigoListo, setCodigoListo] = useState<string | null>(null);
  const esAutopedido = canal === 'kiosco';
  useSinUso(esAutopedido && codigoListo === null, alReiniciar);

  const guardar = (nuevas: Linea[]) => {
    setLineas(nuevas);
    sessionStorage.setItem(clave, JSON.stringify(nuevas));
  };
  const enviado = ({ codigo: numero = '', seguimiento }: Creado) => {
    guardar([]);
    setRevisa(false);
    if (esAutopedido) {
      setCodigoListo(numero);
      return;
    }
    recordarPedido(codigo, {
      codigo: numero,
      seguimiento,
      dia: hoyEnLima(),
    });
    void ir(`/pedido/${seguimiento}`);
  };

  if (codigoListo !== null) {
    return <CodigoDelAutopedido codigo={codigoListo} alSeguir={alReiniciar} />;
  }
  if (carta === undefined) return <Espera problema={problema} volver={volver} />;
  const completas = conPlatos(lineas, carta.platos);
  const unidades = lineas.reduce((suma, { cantidad }) => suma + cantidad, 0);
  return (
    <main className="cuerpo">
      <Platos carta={carta} alElegir={setPlato} />
      {plato && (
        <HojaDePlato
          plato={plato}
          variantes={carta.platos.filter(({ variante_de_id }) => variante_de_id === plato.id)}
          alCerrar={() => {
            setPlato(null);
          }}
          alAgregar={
            canal === undefined
              ? null
              : (linea) => {
                  guardar(agregar(lineas, linea));
                  setPlato(null);
                }
          }
        />
      )}
      {canal !== undefined && unidades > 0 && (
        <button
          type="button"
          className="barra-del-pedido"
          onClick={() => {
            setRevisa(true);
          }}
        >
          <span className="unidades" key={unidades}>
            {unidades}
          </span>
          Ver mi pedido
          <strong>{soles(consumoDe(completas))}</strong>
        </button>
      )}
      {revisa && canal !== undefined && (
        <HojaDelPedido
          codigo={codigo}
          canal={canal}
          portal={portal}
          lineas={completas}
          alCambiar={guardar}
          alCerrar={() => {
            setRevisa(false);
          }}
          alEnviar={enviado}
          alFallar={() => {
            setRevisa(false);
            volver();
          }}
        />
      )}
    </main>
  );
}

export function PantallaDeCarta() {
  const { codigo = '' } = useParams();
  const [parametros] = useSearchParams();
  const [vez, setVez] = useState(0);
  const { datos: portal, problema, volver } = useLectura<Portal>(`/enlaces/${codigo}`, CADA_MINUTO);
  const [reiniciar] = useState(() => () => {
    Object.keys(sessionStorage)
      .filter((clave) => clave.startsWith('carta.pedido.'))
      .forEach((clave) => {
        sessionStorage.removeItem(clave);
      });
    window.scrollTo(0, 0);
    setVez((antes) => antes + 1);
  });
  if (portal === undefined) return <Espera problema={problema} volver={volver} />;

  const pedida = parametros.get('pedir');
  const canal = !portal.recibe_pedidos
    ? undefined
    : portal.tipo === 'local'
      ? portal.canales.find((uno) => uno === pedida)
      : portal.canales[0];
  const enviados = portal.tipo === 'autopedido' ? [] : pedidosEnviados(codigo, hoyEnLima());
  const cerrado = portal.canales.length > 0 && !portal.recibe_pedidos;
  const { titulo, texto, horario } = portal.portal;
  return (
    <Marco
      lugar={portal}
      legales={portal.legales}
      accesoDesde={portal.tipo === 'local' ? codigo : undefined}
      placa={portal.mesa !== null && <Placa rotulo="Mesa" valor={portal.mesa} />}
    >
      <div className={clases('intro', portal.tipo === 'autopedido' && 'intro-tablet')}>
        {titulo && <h2>{titulo}</h2>}
        {texto && <p>{texto}</p>}
        {horario && <p className="tenue">{horario}</p>}
        <Atajos codigo={codigo} portal={portal} {...(canal ? { canal } : {})} />
        {enviados.map((uno) => (
          <Link key={uno.seguimiento} className="mi-pedido" to={`/pedido/${uno.seguimiento}`}>
            <ReceiptText size={18} aria-hidden /> Ver mi pedido {uno.codigo}
          </Link>
        ))}
        {cerrado && (
          <p className="aviso">
            <ListOrdered size={18} aria-hidden />
            {portal.tipo === 'mesa'
              ? 'Mira la carta y pide al mozo. Ahora no se reciben pedidos desde aquí.'
              : 'Ahora no se reciben pedidos. Puedes ver la carta.'}
          </p>
        )}
      </div>
      <Pedir
        key={`${canal ?? ''}-${String(vez)}`}
        codigo={codigo}
        canal={canal}
        portal={portal}
        alReiniciar={reiniciar}
      />
    </Marco>
  );
}
