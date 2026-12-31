import type { Base } from '../datos/base';
import { leerAjuste } from '../datos/base';
import type {
  Comprobante,
  Cuenta,
  Entidad,
  Equipo,
  Maestros,
  Operacion,
  Rechazo,
  Reloj,
  Turno,
} from '../datos/tipos';
import { Enlace } from '../nodo/enlace';
import type { Puesto } from '../operaciones/puesto';
import type { Servidor } from '../sincronizacion/api';
import { MotorDeSincronizacion } from '../sincronizacion/motor';

export type Carta = { [E in Entidad]: Maestros[E][] };

export interface Foto {
  equipo: Equipo | null;
  carta: Carta;
  turno: Turno | null;
  cuentas: Cuenta[];
  cola: Operacion[];
  rechazos: Rechazo[];
  reloj: Reloj;
  revocado: boolean;
}

export interface VentaCobrada {
  cuenta: Cuenta;
  comprobantes: Comprobante[];
}

const CARTA_VACIA: Carta = {
  empresa: [],
  local: [],
  caja: [],
  ambiente: [],
  mesa: [],
  categoria: [],
  producto: [],
  modificador_grupo: [],
  modificador: [],
  producto_modificador_grupo: [],
  combo_componente: [],
  combo_sustituto: [],
  area_preparacion: [],
  impresora: [],
  personalizacion: [],
  ultima_marca: [],
  pedido_del_dia: [],
  nodo_local: [],
  promocion: [],
  cupon: [],
  lista_precio: [],
  precio: [],
  agotado: [],
  tasa_impuesto: [],
  empresa_regimen: [],
  usuario: [],
};

const CAMBIAN_AQUI = ['agotado', 'ultima_marca'] as const;

async function conLoQueCambiaAqui(base: Base, carta: Carta): Promise<Carta> {
  const filas = await Promise.all(
    CAMBIAN_AQUI.map((entidad) => base.getAllFromIndex('maestros', 'entidad', entidad)),
  );
  return {
    ...carta,
    ...Object.fromEntries(
      CAMBIAN_AQUI.map((entidad, i) => [entidad, (filas[i] ?? []).map(({ datos }) => datos)]),
    ),
  };
}

async function leerCarta(base: Base): Promise<Carta> {
  const carta: Record<Entidad, unknown[]> = Object.fromEntries(
    Object.keys(CARTA_VACIA).map((entidad) => [entidad, []]),
  ) as never;
  for (const { entidad, datos } of await base.getAll('maestros')) carta[entidad].push(datos);
  return carta as Carta;
}

export class Tienda {
  readonly puesto: Puesto;
  readonly servidor: Servidor;
  readonly motor: MotorDeSincronizacion;
  readonly enlace: Enlace;
  foto: Foto | null = null;
  readonly #oyentes = new Set<() => void>();
  #marca: string | undefined;
  #vez = 0;

  constructor(puesto: Puesto, servidor: Servidor) {
    this.puesto = puesto;
    this.servidor = servidor;
    this.motor = new MotorDeSincronizacion(puesto, servidor);
    this.enlace = new Enlace(puesto, () => {
      void this.recargar();
    });
    puesto.nodo = this.enlace;
  }

  iniciar = (): (() => void) => {
    const callar = this.motor.escuchar(() => {
      void this.recargar();
    });
    const detener = this.motor.iniciar();
    const soltar = this.enlace.iniciar();
    void this.recargar();
    return () => {
      callar();
      detener();
      soltar();
    };
  };

  escuchar = (oyente: () => void): (() => void) => {
    this.#oyentes.add(oyente);
    return () => this.#oyentes.delete(oyente);
  };

  leer = (): Foto | null => this.foto;

  recargar = async (): Promise<void> => {
    const vez = ++this.#vez;
    const { base } = this.puesto;
    const marca = await leerAjuste(base, 'marca');
    const carta =
      this.foto !== null && marca === this.#marca
        ? await conLoQueCambiaAqui(base, this.foto.carta)
        : await leerCarta(base);
    const [equipo, reloj, revocado, turno, cuentas, cola, rechazos] = await Promise.all([
      leerAjuste(base, 'equipo'),
      leerAjuste(base, 'reloj'),
      leerAjuste(base, 'revocado'),
      base.getFromIndex('turnos', 'estado', 'abierto'),
      base.getAllFromIndex('cuentas', 'estado', 'abierta'),
      base.getAll('cola'),
      base.getAll('rechazos'),
    ]);
    if (vez !== this.#vez) return;
    this.#marca = marca;
    this.foto = {
      equipo: equipo ?? null,
      carta,
      turno: turno ?? null,
      cuentas: cuentas.sort((a, b) => a.abiertaEn.localeCompare(b.abiertaEn)),
      cola,
      rechazos,
      reloj: reloj ?? { desfaseMs: 0, horaVista: 0 },
      revocado: revocado ?? false,
    };
    for (const oyente of this.#oyentes) oyente();
  };

  hacer = async <T>(trabajo: (puesto: Puesto) => Promise<T>): Promise<T> => {
    try {
      return await trabajo(this.puesto);
    } finally {
      await this.recargar();
      this.motor.avisarCambio();
    }
  };

  ventasCobradas = async (): Promise<VentaCobrada[]> => {
    const { base } = this.puesto;
    const [cobradas, anuladas, comprobantes] = await Promise.all([
      base.getAllFromIndex('cuentas', 'estado', 'cobrada'),
      base.getAllFromIndex('cuentas', 'estado', 'anulada'),
      base.getAll('comprobantes'),
    ]);
    const cuando = ({ cobradaEn }: Cuenta) => cobradaEn ?? '';
    return [...cobradas, ...anuladas]
      .sort((a, b) => cuando(b).localeCompare(cuando(a)))
      .map((cuenta) => ({
        cuenta,
        comprobantes: comprobantes.filter(({ cuentaId }) => cuentaId === cuenta.id),
      }));
  };

  ultimosComprobantes = async (cantidad: number): Promise<Comprobante[]> =>
    (await this.puesto.base.getAll('comprobantes'))
      .sort((a, b) => b.emitidoEn.localeCompare(a.emitidoEn) || b.correlativo - a.correlativo)
      .slice(0, cantidad);
}
