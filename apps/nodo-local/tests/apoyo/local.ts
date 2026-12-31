import { createHash, randomUUID } from 'node:crypto';
import { mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { crearNodo, type Nodo } from '../../src/nodo.ts';
import type {
  Comanda,
  Configuracion,
  Cuenta,
  Dispositivo,
  Impresora,
  Linea,
  Trabajo,
} from '../../src/tipos.ts';
import { ImpresoraDePrueba } from './impresora.ts';

export const TOKENS = {
  caja: 'token-caja',
  caja2: 'token-caja-2',
  mozo: 'token-mozo',
  cocina: 'token-cocina',
};
export type Equipo = keyof typeof TOKENS;
export const claveDe = (token: string): string => createHash('sha256').update(token).digest('hex');

export const PARRILLA = 1;
export const BARRA = 2;
export const PANTALLA = 3;
export const ANA = 10;
export const BETO = 11;
export const CAJERA = 12;
export const COCINERO = 13;
const ATENCION = [
  'mesa.abrir',
  'pedido.tomar',
  'comanda.enviar',
  'cuenta.dividir',
  'cuenta.unir',
  'cuenta.transferir',
  'precuenta.imprimir',
];

const dispositivo = (equipo: Equipo, modo: Dispositivo['modo']): Dispositivo => ({
  id: `equipo-${equipo}`,
  nombre: equipo,
  modo,
  clave: claveDe(TOKENS[equipo]),
});

const impresora = (
  id: number,
  nombre: string,
  puerto: number,
  otros: Partial<Impresora>,
): Impresora => ({
  id,
  nombre,
  conexion: 'red',
  ip: '127.0.0.1',
  puerto,
  nombre_sistema: null,
  ancho_mm: 80,
  area_preparacion_id: null,
  uso: 'comanda',
  abre_cajon: false,
  ...otros,
});

export interface Respuesta {
  estado: number;
  codigo?: string;
  cuenta: Cuenta;
  nueva: Cuenta;
  comandas: (Comanda & { trabajo: Trabajo | null })[];
  trabajo: Trabajo;
  [campo: string]: unknown;
}

export class LocalDePrueba {
  parrilla = new ImpresoraDePrueba();
  barra = new ImpresoraDePrueba();
  caja = new ImpresoraDePrueba();
  carpeta = mkdtempSync(join(tmpdir(), 'nodo-prueba-'));
  nodo!: Nodo;
  configuracion!: Configuracion;
  url = '';

  async abrir(cambios: Partial<Configuracion> = {}): Promise<this> {
    await Promise.all([this.parrilla.encender(), this.barra.encender(), this.caja.encender()]);
    this.configuracion = {
      local: { id: 7, nombre: 'Miraflores' },
      zona_horaria: 'America/Lima',
      origenes: ['https://pos.cartacloud.com'],
      comprobante_sin_firma: 'permitido',
      areas: [
        { id: PARRILLA, nombre: 'Parrilla', usa_pantalla: false },
        { id: BARRA, nombre: 'Barra', usa_pantalla: false },
        { id: PANTALLA, nombre: 'Cocina fría', usa_pantalla: true },
      ],
      impresoras: [
        impresora(1, 'Parrilla', this.parrilla.puerto, { area_preparacion_id: PARRILLA }),
        impresora(2, 'Barra', this.barra.puerto, { area_preparacion_id: BARRA, ancho_mm: 58 }),
        impresora(3, 'Caja', this.caja.puerto, { uso: 'comprobante', abre_cajon: true }),
      ],
      mesas: [
        { id: 105, numero: 5 },
        { id: 106, numero: 6 },
      ],
      usuarios: [
        { id: ANA, nombre: 'Ana', capacidades: ATENCION },
        { id: BETO, nombre: 'Beto', capacidades: ATENCION },
        { id: CAJERA, nombre: 'Carla', capacidades: [...ATENCION, 'venta.cobrar'] },
        { id: COCINERO, nombre: 'Coco', capacidades: [] },
      ],
      dispositivos: [
        dispositivo('caja', 'caja'),
        dispositivo('caja2', 'caja'),
        dispositivo('mozo', 'mozo'),
        dispositivo('cocina', 'cocina'),
      ],
      ...cambios,
    };
    await this.encender();
    return this;
  }

  async encender(): Promise<void> {
    this.nodo = crearNodo({
      carpeta: this.carpeta,
      esperas: { estadoMs: 80, impresionMs: 600, conexionMs: 400 },
    });
    this.nodo.almacen.guardarConfiguracion(this.configuracion);
    const puerto = await this.nodo.escuchar(0, '127.0.0.1');
    this.url = `http://127.0.0.1:${String(puerto)}`;
  }

  async reiniciar(): Promise<void> {
    await this.nodo.detener();
    await this.encender();
  }

  async cerrar(): Promise<void> {
    await this.nodo.detener();
    await Promise.all([this.parrilla.apagar(), this.barra.apagar(), this.caja.apagar()]);
    rmSync(this.carpeta, { recursive: true, force: true });
  }

  async pedir(
    ruta: string,
    opciones: {
      equipo?: Equipo;
      usuario?: number;
      cuerpo?: unknown;
      cabeceras?: Record<string, string>;
    } = {},
  ): Promise<Respuesta> {
    const { equipo = 'mozo', usuario = ANA, cuerpo, cabeceras } = opciones;
    const respuesta = await fetch(this.url + ruta, {
      method: cuerpo === undefined ? 'GET' : 'POST',
      headers: {
        Authorization: `Bearer ${claveDe(TOKENS[equipo])}`,
        'X-Usuario-Id': String(usuario),
        'Content-Type': 'application/json',
        ...cabeceras,
      },
      ...(cuerpo === undefined ? {} : { body: JSON.stringify(cuerpo) }),
    });
    return { ...((await respuesta.json()) as Respuesta), estado: respuesta.status };
  }

  operar(
    tipo: string,
    venta_id: string,
    datos: unknown = {},
    quien: { equipo?: Equipo; usuario?: number; uuid?: string } = {},
  ): Promise<Respuesta> {
    return this.pedir('/cuentas/operaciones', {
      ...quien,
      cuerpo: {
        operacion_uuid: quien.uuid ?? randomUUID(),
        tipo,
        venta_id,
        ocurrido_en: '2026-12-31T20:15:00-05:00',
        datos,
      },
    });
  }

  async mesaCon(lineas: Partial<Linea>[], mesa_id = 105): Promise<Cuenta> {
    const { cuenta } = await this.operar('abrir_cuenta', randomUUID(), {
      canal: 'salon',
      mesa_id,
      dia_operativo: '2026-12-31',
      lineas: lineas.map(linea),
    });
    return cuenta;
  }

  enviarTodo(cuenta: Cuenta, uuid?: string): Promise<Respuesta> {
    return this.operar(
      'enviar_tanda',
      cuenta.venta_id,
      {
        linea_ids: cuenta.lineas.filter(({ envio }) => envio === 'sin_enviar').map(({ id }) => id),
      },
      uuid === undefined ? {} : { uuid },
    );
  }
}

export const linea = (cambios: Partial<Linea> = {}) => ({
  id: randomUUID(),
  producto_id: 1,
  nombre: 'Anticucho',
  cantidad_mil: 1000,
  precio_cent: 2500,
  modificadores: [],
  nota: '',
  afectacion_igv: '10',
  aplica_icbper: false,
  area_preparacion_id: PARRILLA,
  ...cambios,
});
