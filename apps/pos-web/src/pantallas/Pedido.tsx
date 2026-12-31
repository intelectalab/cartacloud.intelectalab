import { ArrowLeft, ChevronUp, HandCoins } from 'lucide-react';
import { useRef, useState } from 'react';
import { Boton } from '../componentes/Boton';
import { Hoja } from '../componentes/Hoja';
import { Vacio } from '../componentes/Vacio';
import type { Cuenta, Linea } from '../datos/tipos';
import {
  platosPara,
  nombreDeCuenta,
  type PlatoDeCarta,
  totalesConOfertas,
} from '../estado/calculos';
import { useAhora, useFoto, useHacer, usePersona } from '../estado/contexto';
import { gruposDelProducto } from '../dominio/carta';
import { FallaDelNodo } from '../nodo/cliente';
import { soltarCobro, tomarParaCobro } from '../operaciones/cocina';
import type { CobroHecho } from '../operaciones/cobro';
import type { EleccionDelCombo } from '../operaciones/combos';
import { agregarProducto, type Destino } from '../operaciones/cuentas';
import { clases } from '../util/clases';
import { soles } from '../util/dinero';
import { CartaParaPedir } from './CartaParaPedir';
import { Cobrado } from './Cobrado';
import { Cobro } from './Cobro';
import { Cupones } from './Cupones';
import { DetalleDeCuenta } from './DetalleDeCuenta';
import { Dividir } from './Dividir';
import { EditarLinea } from './EditarLinea';
import { EnviarACocina } from './EnviarACocina';
import { MoverCuenta } from './MoverCuenta';
import { Opciones } from './Opciones';
import { PonerDescuento } from './PonerDescuento';

export type AccionDeCuenta =
  'cobrar' | 'dividir' | 'unir' | 'transferir' | 'descuento' | 'cocina' | 'cupon';

export function Pedido({
  destino,
  alCambiarDestino,
  alVolver,
}: {
  destino: Destino;
  alCambiarDestino: (destino: Destino) => void;
  alVolver: () => void;
}) {
  const foto = useFoto();
  const persona = usePersona();
  const ahora = useAhora();
  const { hacer } = useHacer();
  const [plato, setPlato] = useState<PlatoDeCarta | null>(null);
  const [linea, setLinea] = useState<Linea | null>(null);
  const [accion, setAccion] = useState<AccionDeCuenta | null>(null);
  const [cobrado, setCobrado] = useState<CobroHecho | null>(null);
  const [cuentaAbierta, setCuentaAbierta] = useState(false);
  const [cobraOtro, setCobraOtro] = useState(false);
  const agregando = useRef<Promise<string | null>>(Promise.resolve(null));

  if (cobrado) return <Cobrado cobro={cobrado} alTerminar={alVolver} />;

  const cuenta =
    'cuentaId' in destino ? foto.cuentas.find(({ id }) => id === destino.cuentaId) : undefined;
  const mesaId = cuenta?.mesaId ?? ('mesaId' in destino ? destino.mesaId : null);
  const canal = cuenta?.canal ?? ('canal' in destino ? destino.canal : 'salon');
  const hermanas = foto.cuentas.filter((otra) => mesaId !== null && otra.mesaId === mesaId);
  const mesa = foto.carta.mesa.find(({ id }) => id === mesaId);
  const titulo = cuenta
    ? nombreDeCuenta(foto, cuenta)
    : mesa
      ? `Mesa ${String(mesa.numero)}`
      : canal === 'para_llevar'
        ? 'Para llevar'
        : 'Pedido nuevo';

  const agregar = async (
    productoId: number,
    modificadores: number[],
    nota: string,
    cantidad: number,
    componentes?: EleccionDelCombo[],
  ) => {
    const guardado = agregando.current.then(async (creadaId) => {
      const cuentaId = cuenta?.id ?? creadaId;
      const hecha = await hacer((puesto) =>
        agregarProducto(puesto, persona.id, {
          destino: cuentaId === null ? destino : { cuentaId },
          productoId,
          modificadores,
          nota,
          cantidad,
          ...(componentes ? { componentes } : {}),
        }),
      );
      if (hecha && cuentaId === null) alCambiarDestino({ cuentaId: hecha.id });
      return hecha?.id ?? null;
    });
    agregando.current = guardado.then((id) => id ?? cuenta?.id ?? null);
    return (await guardado) !== null;
  };

  const elegir = (elegido: PlatoDeCarta) => {
    const { carta } = foto;
    const conOpciones =
      gruposDelProducto(
        elegido.producto.id,
        carta.producto_modificador_grupo,
        carta.modificador_grupo,
        carta.modificador,
      ).length > 0;
    if (conOpciones || elegido.presentaciones.length > 0 || elegido.producto.tipo === 'combo') {
      setPlato(elegido);
    } else void agregar(elegido.producto.id, [], '', 1);
  };

  const cerrarAccion = () => {
    setAccion(null);
  };
  const empezarACobrar = async (forzar: boolean) => {
    if (!cuenta) return;
    setCobraOtro(false);
    const tomada = await hacer(
      async (puesto) => {
        await tomarParaCobro(puesto, persona.id, cuenta.id, forzar);
        return true;
      },
      (motivo) => {
        const deOtro = motivo instanceof FallaDelNodo && motivo.codigo === 'cuenta_en_cobro';
        if (deOtro) setCobraOtro(true);
        return deOtro;
      },
    );
    if (tomada) setAccion('cobrar');
  };
  const actuar = (elegida: AccionDeCuenta) => {
    if (elegida === 'cobrar') void empezarACobrar(false);
    else setAccion(elegida);
  };
  const irA = (otra: Cuenta) => {
    cerrarAccion();
    alCambiarDestino({ cuentaId: otra.id });
  };

  return (
    <div className="pedido">
      <CartaParaPedir
        platos={platosPara(foto, canal, ahora)}
        categorias={foto.carta.categoria}
        cabeza={<Boton icono={ArrowLeft} variante="tenue" nombre="Volver" onClick={alVolver} />}
        alElegir={elegir}
      />
      <aside className={clases('cuenta', cuentaAbierta && 'cuenta-abierta')}>
        <button
          type="button"
          className="cuenta-asa"
          aria-expanded={cuentaAbierta}
          onClick={() => {
            setCuentaAbierta(!cuentaAbierta);
          }}
        >
          <ChevronUp size={20} aria-hidden />
          <span>{titulo}</span>
          <strong>{soles(cuenta ? totalesConOfertas(foto, cuenta).consumoCent : 0)}</strong>
        </button>
        <DetalleDeCuenta
          titulo={titulo}
          cuenta={cuenta}
          hermanas={hermanas}
          alElegirCuenta={irA}
          alTocarLinea={setLinea}
          alActuar={actuar}
        />
      </aside>

      {plato && (
        <Opciones
          plato={plato}
          alAgregar={async (...datos) => {
            if (await agregar(...datos)) setPlato(null);
          }}
          alCerrar={() => {
            setPlato(null);
          }}
        />
      )}
      {cuenta && linea && (
        <EditarLinea
          cuenta={cuenta}
          linea={linea}
          alCerrar={() => {
            setLinea(null);
          }}
          alVaciar={alVolver}
        />
      )}
      {cuenta && accion === 'descuento' && (
        <PonerDescuento cuenta={cuenta} linea={null} alCerrar={cerrarAccion} />
      )}
      {cuenta && accion === 'dividir' && (
        <Dividir cuenta={cuenta} alDividir={irA} alCerrar={cerrarAccion} />
      )}
      {cuenta && (accion === 'unir' || accion === 'transferir') && (
        <MoverCuenta cuenta={cuenta} modo={accion} alMover={irA} alCerrar={cerrarAccion} />
      )}
      {cuenta && accion === 'cobrar' && (
        <Cobro
          cuenta={cuenta}
          titulo={titulo}
          alCobrar={setCobrado}
          alCerrar={() => {
            cerrarAccion();
            void hacer((puesto) => soltarCobro(puesto, persona.id, cuenta.id));
          }}
        />
      )}
      {cuenta && accion === 'cupon' && <Cupones cuenta={cuenta} alCerrar={cerrarAccion} />}
      {cuenta && accion === 'cocina' && <EnviarACocina cuenta={cuenta} alCerrar={cerrarAccion} />}
      {cobraOtro && (
        <Hoja
          titulo="Ya la están cobrando"
          alCerrar={() => {
            setCobraOtro(false);
          }}
          pie={
            <Boton
              grande
              ancho
              onClick={() => {
                void empezarACobrar(true);
              }}
            >
              Cobrar aquí
            </Boton>
          }
        >
          <Vacio
            icono={HandCoins}
            titulo={`La cobra ${cuenta?.nodo?.enCobro?.nombre ?? 'otra caja'}`}
          >
            Cóbrala aquí solo si allá ya no la van a cobrar.
          </Vacio>
        </Hoja>
      )}
    </div>
  );
}
