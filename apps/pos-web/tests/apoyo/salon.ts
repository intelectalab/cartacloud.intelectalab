import { randomUUID } from 'node:crypto';
import { LocalDePrueba, claveDe } from '../../../nodo-local/tests/apoyo/local';
import { enTransaccion, guardarAjuste } from '../../src/datos/base';
import type { Autorizacion } from '../../src/datos/tipos';
import { Enlace } from '../../src/nodo/enlace';
import { abrirTurno } from '../../src/operaciones/turno';
import { CAJERO, MOZO, SUPERVISOR } from './datos';
import { crearPuesto, type PuestoDePrueba } from './puesto';

export const PARRILLA = 1;
export const COCINA_FRIA = 3;
const ATENCION = [
  'mesa.abrir',
  'pedido.tomar',
  'comanda.enviar',
  'cuenta.dividir',
  'cuenta.unir',
  'cuenta.transferir',
  'precuenta.imprimir',
];

export interface EquipoDelSalon {
  puesto: PuestoDePrueba;
  enlace: Enlace;
}

export class SalonDePrueba {
  readonly local = new LocalDePrueba();
  readonly #tokens = new Map<string, 'caja' | 'mozo' | 'cocina'>();

  async abrir(): Promise<this> {
    await this.local.abrir({
      local: { id: 1, nombre: 'Miraflores' },
      mesas: [1, 2, 3].map((id) => ({ id, numero: id })),
      usuarios: [
        { id: CAJERO, nombre: 'Rosa', capacidades: [...ATENCION, 'venta.cobrar'] },
        { id: SUPERVISOR, nombre: 'Luis', capacidades: [...ATENCION, 'venta.cobrar'] },
        { id: MOZO, nombre: 'Ana', capacidades: ATENCION },
      ],
      dispositivos: [],
    });
    return this;
  }

  async equipo(modo: 'caja' | 'mozo' | 'cocina', caja = 1): Promise<EquipoDelSalon> {
    const puesto = await crearPuesto(caja);
    const token = randomUUID();
    const dispositivoId = randomUUID();
    await enTransaccion(puesto.base, async (escritura) => {
      await guardarAjuste(escritura, 'equipo', {
        dispositivoId,
        token,
        nombre: `${modo} ${String(caja)}`,
        modo,
        localId: 1,
        cajaId: modo === 'caja' ? caja : null,
      });
      const maestros = escritura.objectStore('maestros');
      for (const fila of await maestros.index('entidad').getAll('usuario')) {
        const usuario = fila.datos as { capacidades: string[] };
        usuario.capacidades = [...new Set([...usuario.capacidades, ...ATENCION])];
        await maestros.put(fila);
      }
      for (const fila of await maestros.index('entidad').getAll('producto')) {
        const producto = fila.datos as { id: number; areaPreparacionId: number | null };
        producto.areaPreparacionId = producto.id === 2 ? COCINA_FRIA : PARRILLA;
        await maestros.put(fila);
      }
      await maestros.put({
        entidad: 'impresora',
        clave: '3',
        datos: {
          id: 3,
          nombre: 'Caja',
          ip: '127.0.0.1',
          puerto: 9100,
          anchoMm: 80,
          areaPreparacionId: null,
          uso: 'comprobante',
          abreCajon: true,
        },
      });
    });
    this.#tokens.set(token, modo);
    this.local.configuracion = {
      ...this.local.configuracion,
      dispositivos: [
        ...this.local.configuracion.dispositivos,
        { id: dispositivoId, nombre: `${modo} ${String(caja)}`, modo, clave: claveDe(token) },
      ],
    };
    this.local.nodo.almacen.guardarConfiguracion(this.local.configuracion);
    const enlace = new Enlace(puesto);
    puesto.nodo = enlace;
    await enlace.usar(this.local.url);
    if (modo === 'caja') await abrirTurno(puesto, CAJERO, 5000);
    return { puesto, enlace };
  }
}

export const permiso = (capacidad: string, objetoId: string): Autorizacion => ({
  id: randomUUID(),
  capacidad,
  solicitadoPor: MOZO,
  autorizadoPor: SUPERVISOR,
  objetoTipo: 'venta',
  objetoId,
  ocurridoEn: '2026-12-31T18:00:00.000Z',
});
