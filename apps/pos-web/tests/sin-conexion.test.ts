import { describe, expect, it } from 'vitest';
import { enTransaccion, leerAjuste } from '../src/datos/base';
import { cobrar } from '../src/operaciones/cobro';
import type { Puesto } from '../src/operaciones/puesto';
import { abrirTurno, declararArqueo } from '../src/operaciones/turno';
import { crearServidor } from '../src/sincronizacion/api';
import { esperaTras, MotorDeSincronizacion } from '../src/sincronizacion/motor';
import { registrarEquipo } from '../src/sincronizacion/registro';
import { CAJERO } from './apoyo/datos';
import { conTurno, crearPuesto, enEfectivo, falla, pedir, TARDE, vender } from './apoyo/puesto';
import { ServidorDePrueba } from './apoyo/servidor';

const MINUTO = 60_000;
const motorDe = (puesto: Puesto, servidor: ServidorDePrueba) =>
  new MotorDeSincronizacion(puesto, crearServidor(servidor.buscar));
const contado = { tarjeta: 0, yape: 0, plin: 0, transferencia: 0, tarjeta_regalo: 0 };

describe('las seis de operación sin conexión', () => {
  it('1. venta completa sin red: al reconectar llega una sola vez', async () => {
    const servidor = new ServidorDePrueba();
    servidor.conRed = false;
    const puesto = await conTurno();
    const motor = motorDe(puesto, servidor);
    const { id } = await pedir(puesto, 2, 1);
    await motor.sincronizar();
    await cobrar(puesto, CAJERO, { cuentaId: id, bolsas: 0, partes: [enEfectivo(800, 1000)] });
    await motor.sincronizar();
    expect(motor.estado.enLinea).toBe(false);
    await declararArqueo(puesto, CAJERO, {
      declarado: { ...contado, efectivo: 5800 },
      hayRed: motor.estado.enLinea,
    });

    servidor.conRed = true;
    await motor.sincronizar();
    await motor.sincronizar();
    expect(servidor.recibidas.map(({ tipo }) => tipo)).toEqual([
      'turno.abrir',
      'venta.registrar',
      'comprobante.emitir',
      'turno.cerrar',
    ]);
    expect(await puesto.base.count('cola')).toBe(0);
    expect((await puesto.base.getAll('turnos'))[0]?.estado).toBe('cerrado');
  });

  it('2. corte a mitad del lote: ni se pierde ni se duplica', async () => {
    const servidor = new ServidorDePrueba();
    const puesto = await conTurno();
    for (let i = 0; i < 5; i++) await vender(puesto);
    const motor = motorDe(puesto, servidor);
    servidor.cortarDespuesDe = 4;
    await motor.sincronizar();
    expect(servidor.recibidas).toHaveLength(4);
    expect(await puesto.base.count('cola')).toBe(11);

    servidor.conRed = true;
    servidor.perderRespuesta = true;
    await motor.sincronizar();
    expect(await puesto.base.count('cola')).toBe(11);
    await motor.sincronizar();
    expect(await puesto.base.count('cola')).toBe(0);
    expect(servidor.aplicadas('venta.registrar')).toHaveLength(5);
    expect(servidor.numeros()).toEqual(['B001-1', 'B001-2', 'B001-3', 'B001-4', 'B001-5']);
  });

  it('3. la misma operación cinco veces es como una', async () => {
    const servidor = new ServidorDePrueba();
    const puesto = await conTurno();
    await vender(puesto);
    const cola = await puesto.base.getAll('cola');
    const motor = motorDe(puesto, servidor);
    for (let i = 0; i < 5; i++) {
      await enTransaccion(puesto.base, async (escritura) => {
        for (const operacion of cola) await escritura.objectStore('cola').put(operacion);
      });
      await motor.sincronizar();
      expect(await puesto.base.count('cola')).toBe(0);
    }
    expect(servidor.recibidas).toHaveLength(3);
    expect(await puesto.base.count('rechazos')).toBe(0);
  });

  it('4. cerrar el navegador con la cola llena: sigue ahí y se vacía sola', async () => {
    const servidor = new ServidorDePrueba();
    const puesto = await conTurno();
    await vender(puesto);
    const antes = await puesto.base.getAll('cola');
    await puesto.reabrir();
    expect(await puesto.base.getAll('cola')).toEqual(antes);
    expect((await vender(puesto)).comprobantes[0]?.correlativo).toBe(2);
    await motorDe(puesto, servidor).sincronizar();
    expect(await puesto.base.count('cola')).toBe(0);
    expect(servidor.numeros()).toEqual(['B001-1', 'B001-2']);
  });

  it('5. dos cajas sin red durante una hora: nada choca', async () => {
    const servidor = new ServidorDePrueba();
    servidor.series.push({
      id: 3,
      tipo: '03',
      serie: 'B002',
      ultimo_correlativo_recibido: 0,
      estado: 'activa',
    });
    const cajas = [await conTurno(1), await conTurno(2)];
    for (let i = 0; i < 12; i++) {
      for (const caja of cajas) {
        await vender(caja);
        caja.avanzar(5 * MINUTO);
      }
    }
    await Promise.all(cajas.map((caja) => motorDe(caja, servidor).sincronizar()));
    expect(new Set(servidor.numeros()).size).toBe(24);
    expect(servidor.aplicadas('venta.registrar')).toHaveLength(24);
    for (const caja of cajas) expect(await caja.base.count('rechazos')).toBe(0);
  });

  it.todo('6. mozo y caja sobre la misma mesa: necesita el nodo local, que aún no existe');
});

describe('salvaguardas', () => {
  it('reloj 15 minutos atrás respecto del servidor: no emite hasta corregirlo', async () => {
    const servidor = new ServidorDePrueba();
    servidor.hora = () => TARDE + 15 * MINUTO;
    const puesto = await conTurno();
    const motor = motorDe(puesto, servidor);
    await motor.sincronizar();
    const { id } = await pedir(puesto);
    const pago = { cuentaId: id, bolsas: 0, partes: [enEfectivo(800)] };
    expect(await falla(cobrar(puesto, CAJERO, pago))).toBe('reloj_desfasado');
    puesto.poner(TARDE + 15 * MINUTO);
    await motor.sincronizar();
    expect((await cobrar(puesto, CAJERO, pago)).comprobantes).toHaveLength(1);
  });

  it('traspaso forzado: el equipo nuevo recibe series nuevas y ningún número se repite', async () => {
    const servidor = new ServidorDePrueba();
    const perdido = await conTurno();
    await vender(perdido);
    servidor.series = servidor.series.map((serie) => ({ ...serie, estado: 'congelada' }));
    servidor.series.push({
      id: 9,
      tipo: '03',
      serie: 'B003',
      ultimo_correlativo_recibido: 0,
      estado: 'activa',
    });
    const nuevo = await crearPuesto(1, { conDatos: false });
    const api = crearServidor(servidor.buscar);
    await registrarEquipo(nuevo, api, { codigo: 'ABCD-1234', nombre: 'PC caja 1' });
    await new MotorDeSincronizacion(nuevo, api).sincronizar();
    await abrirTurno(nuevo, CAJERO, 0);
    await vender(nuevo);
    await motorDe(nuevo, servidor).sincronizar();
    await motorDe(perdido, servidor).sincronizar();
    expect(servidor.numeros().sort()).toEqual(['B001-1', 'B003-1']);
  });
});

describe('sincronización', () => {
  it('la descarga nunca hace retroceder el correlativo', async () => {
    const servidor = new ServidorDePrueba();
    const puesto = await conTurno();
    servidor.detenerEn = 'turno.abrir';
    await vender(puesto);
    const motor = motorDe(puesto, servidor);
    await motor.sincronizar();
    expect((await vender(puesto)).comprobantes[0]?.correlativo).toBe(2);
    servidor.series = servidor.series.map((serie) => ({
      ...serie,
      ultimo_correlativo_recibido: 40,
    }));
    await motor.sincronizar();
    expect((await vender(puesto)).comprobantes[0]?.correlativo).toBe(41);
  });

  it('lo pendiente se conserva y no se insiste sin pausa', async () => {
    const servidor = new ServidorDePrueba();
    servidor.detenerEn = 'venta.registrar';
    const puesto = await conTurno();
    await vender(puesto);
    const motor = motorDe(puesto, servidor);
    await motor.sincronizar();
    expect(servidor.lotes).toHaveLength(1);
    expect(await puesto.base.count('cola')).toBe(2);
    expect(motor.estado).toMatchObject({ enLinea: true, problema: 'detenida' });
  });

  it('lo que se guarda mientras termina una sincronización sube enseguida', async () => {
    const servidor = new ServidorDePrueba();
    const puesto = await conTurno();
    let alDescargar: (() => Promise<unknown>) | null = () => vender(puesto);
    const api = crearServidor(async (direccion, opciones) => {
      const respuesta = await servidor.buscar(direccion, opciones);
      if (direccion.includes('/descarga') && alDescargar) {
        const guardar = alDescargar;
        alDescargar = null;
        await guardar();
        motor.avisarCambio();
      }
      return respuesta;
    });
    const motor = new MotorDeSincronizacion(puesto, api);
    await motor.sincronizar();
    expect(await puesto.base.count('cola')).toBe(0);
  });

  it('lo rechazado sale de la cola, queda visible y no desaparece', async () => {
    const servidor = new ServidorDePrueba();
    servidor.series = [];
    const puesto = await conTurno();
    const { comprobantes } = await vender(puesto);
    await motorDe(puesto, servidor).sincronizar();
    expect(await puesto.base.count('cola')).toBe(0);
    expect(await puesto.base.getAll('rechazos')).toMatchObject([
      { motivo: 'serie_ajena', detalle: 'La serie es de otra caja' },
    ]);
    expect(await puesto.base.get('comprobantes', comprobantes[0]?.id ?? '')).toBeDefined();
  });

  it('sube más de 200 en varios lotes', async () => {
    const servidor = new ServidorDePrueba();
    const puesto = await conTurno();
    for (let i = 0; i < 101; i++) await vender(puesto);
    await motorDe(puesto, servidor).sincronizar();
    expect(servidor.lotes).toEqual([200, 3]);
    expect(await puesto.base.count('cola')).toBe(0);
  });

  it('la secuencia sigue creciendo después de vaciar la cola', async () => {
    const puesto = await conTurno();
    await motorDe(puesto, new ServidorDePrueba()).sincronizar();
    await vender(puesto);
    expect((await puesto.base.getAll('cola')).map(({ secuencia }) => secuencia)).toEqual([2, 3]);
  });

  it('dos avisos a la vez suben una sola vez', async () => {
    const servidor = new ServidorDePrueba();
    const puesto = await conTurno();
    const motor = motorDe(puesto, servidor);
    await Promise.all([motor.sincronizar(), motor.sincronizar()]);
    expect(servidor.lotes).toEqual([1]);
  });

  it('un equipo dado de baja sube lo suyo y lo dice', async () => {
    const servidor = new ServidorDePrueba();
    servidor.revocado = true;
    const puesto = await conTurno();
    const motor = motorDe(puesto, servidor);
    await motor.sincronizar();
    expect(await puesto.base.count('cola')).toBe(0);
    expect(motor.estado.problema).toBe('revocado');
    expect(await leerAjuste(puesto.base, 'revocado')).toBe(true);
  });

  it('una falla del servidor no cuenta como tener red para cerrar', async () => {
    const servidor = new ServidorDePrueba();
    servidor.falla = 500;
    const puesto = await conTurno();
    const motor = motorDe(puesto, servidor);
    await motor.sincronizar();
    expect(motor.estado).toMatchObject({ enLinea: false, problema: 'falla' });
    expect(await puesto.base.count('cola')).toBe(1);
  });

  it('un turno que ya cerró aquí no revive con la descarga', async () => {
    const servidor = new ServidorDePrueba();
    const puesto = await conTurno();
    const [turno] = await puesto.base.getAll('turnos');
    await declararArqueo(puesto, CAJERO, {
      declarado: { ...contado, efectivo: 5000 },
      hayRed: false,
    });
    servidor.turnoAbierto = [
      {
        id: turno?.id,
        dia_operativo: '2026-12-31',
        abierto_por: 1,
        abierto_en: turno?.abiertoEn,
        fondo_cent: 5000,
      },
    ];
    servidor.detenerEn = 'turno.cerrar';
    const motor = motorDe(puesto, servidor);
    await motor.sincronizar();
    expect(motor.estado.problema).toBe('detenida');
    expect(await puesto.base.countFromIndex('turnos', 'estado', 'abierto')).toBe(0);
  });

  it('un equipo nuevo continúa el turno que quedó abierto', async () => {
    const servidor = new ServidorDePrueba();
    servidor.turnoAbierto = [
      {
        id: crypto.randomUUID(),
        dia_operativo: '2026-12-31',
        abierto_por: 1,
        abierto_en: '2026-12-31T15:00:00Z',
        fondo_cent: 5000,
      },
    ];
    const puesto = await crearPuesto();
    await motorDe(puesto, servidor).sincronizar();
    expect((await vender(puesto)).comprobantes).toHaveLength(1);
  });

  it('el código vencido se explica y no registra nada', async () => {
    const puesto = await crearPuesto(1, { conDatos: false });
    const api = crearServidor(new ServidorDePrueba().buscar);
    await expect(
      registrarEquipo(puesto, api, { codigo: 'OTRO', nombre: 'PC' }),
    ).rejects.toMatchObject({ titulo: 'El código ya no sirve' });
    expect(await leerAjuste(puesto.base, 'equipo')).toBeUndefined();
  });

  it('envía cada operación como la pide el contrato', async () => {
    const servidor = new ServidorDePrueba();
    const puesto = await conTurno();
    const { id } = await pedir(puesto);
    await cobrar(puesto, CAJERO, {
      cuentaId: id,
      bolsas: 1,
      partes: [
        {
          ...enEfectivo(850, 1000),
          tipo: '01',
          cliente: { tipoDoc: '6', numDoc: '20123456786', nombre: 'Puerto SAC' },
        },
      ],
    });
    await motorDe(puesto, servidor).sincronizar();
    expect(servidor.aplicadas('venta.registrar')[0]?.datos).toMatchObject({
      venta_id: id,
      canal: 'salon',
      mesa_id: 1,
      bolsas: 1,
      pagos: [{ forma: 'efectivo', monto_cent: 850, recibido_cent: 1000, vuelto_cent: 150 }],
      lineas: [{ nombre: 'Chicha morada', precio_unit_cent: 800, tasa_bp: 1050, igv_cent: 76 }],
      totales: {
        consumo_cent: 800,
        descuento_cent: 0,
        recargo_cent: 0,
        icbper_cent: 50,
        propina_cent: 0,
        total_cent: 850,
      },
    });
    expect(servidor.aplicadas('comprobante.emitir')[0]?.datos).toMatchObject({
      serie: 'F001',
      correlativo: 1,
      regimen_igv: 'restaurante_mype',
      cliente: { tipo_doc: '6', num_doc: '20123456786' },
      detalle: [{ descripcion: 'Chicha morada', icbper_bolsas: 1, igv_cent: 76 }],
    });
  });

  it('espera cada vez más entre intentos, hasta cinco minutos', () => {
    expect([1, 2, 3].map(esperaTras)).toEqual([2000, 4000, 8000]);
    expect(esperaTras(50)).toBe(5 * MINUTO);
  });
});
