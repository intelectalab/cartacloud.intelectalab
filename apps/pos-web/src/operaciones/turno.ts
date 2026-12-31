import { enTransaccion, type Escritura } from '../datos/base';
import { ErrorDelPos } from '../datos/error-del-pos';
import type {
  Autorizacion,
  Cuenta,
  DiferenciaPorForma,
  Movimiento,
  TipoDeMovimiento,
  Turno,
} from '../datos/tipos';
import {
  compararArqueo,
  esMonto,
  esperadoPorForma,
  faltanteDe,
  type MontosPorForma,
} from '../dominio/caja';
import { diaOperativo } from '../dominio/fechas';
import {
  aperturaDe,
  encolar,
  exigirPermiso,
  horaDe,
  leerEquipo,
  leerLugar,
  leerTodos,
  turnoAbierto,
  usarAutorizacion,
  type Puesto,
} from './puesto';

export const abrirTurno = (puesto: Puesto, usuarioId: number, fondoCent: number): Promise<Turno> =>
  enTransaccion(puesto.base, async (escritura) => {
    await exigirPermiso(escritura, usuarioId, 'turno.abrir');
    if (!esMonto(fondoCent)) throw new ErrorDelPos('monto_invalido');
    const turnos = escritura.objectStore('turnos');
    if ((await turnos.index('estado').count('abierto')) > 0) {
      throw new ErrorDelPos('turno_ya_abierto');
    }
    const { empresa, local } = await leerLugar(escritura);
    const operacionUuid = crypto.randomUUID();
    const turno: Turno = {
      operacionUuid,
      id: crypto.randomUUID(),
      diaOperativo: diaOperativo(new Date(puesto.ahora()), empresa.zonaHoraria, local.horaCorte),
      abiertoPor: usuarioId,
      abiertoEn: horaDe(puesto),
      fondoCent,
      continuado: false,
      estado: 'abierto',
      cerradoPor: null,
      cerradoEn: null,
      declaraciones: [],
    };
    await turnos.add(turno);
    await encolar(escritura, puesto, {
      tipo: 'turno.abrir',
      usuarioId,
      operacionUuid,
      datos: {
        turnoId: turno.id,
        diaOperativo: turno.diaOperativo,
        abiertoEn: turno.abiertoEn,
        fondoCent,
      },
    });
    return turno;
  });

export const moverCaja = (
  puesto: Puesto,
  usuarioId: number,
  { tipo, montoCent, causa }: { tipo: TipoDeMovimiento; montoCent: number; causa: string },
): Promise<Movimiento> =>
  enTransaccion(puesto.base, async (escritura) => {
    await exigirPermiso(escritura, usuarioId, 'caja.movimiento');
    const turno = await turnoAbierto(escritura);
    if (!esMonto(montoCent) || montoCent === 0) throw new ErrorDelPos('monto_invalido');
    if (causa.trim() === '') throw new ErrorDelPos('causa_faltante');
    const movimiento: Movimiento = {
      id: crypto.randomUUID(),
      turnoId: turno.id,
      tipo,
      montoCent,
      causa: causa.trim(),
      usuarioId,
      ocurridoEn: horaDe(puesto),
    };
    await escritura.objectStore('movimientos').add(movimiento);
    const { id, usuarioId: _usuario, ...datos } = movimiento;
    await encolar(escritura, puesto, {
      tipo: 'caja.movimiento',
      usuarioId,
      dependeDe: aperturaDe(turno),
      datos: { movimientoId: id, ...datos },
    });
    return movimiento;
  });

export type Impedimento =
  | 'ventas_por_cobrar'
  | 'cola_pendiente'
  | 'segunda_declaracion_sin_autorizacion'
  | 'faltante_sin_autorizacion';

export interface ResultadoDelCierre {
  turno: Turno;
  impedimentos: Impedimento[];
  detalle: DiferenciaPorForma[] | null;
  cuentasPorCobrar: Cuenta[];
  colaPendiente: number;
}

async function esperadoDel(escritura: Escritura, turno: Turno) {
  const cuentas = await escritura.objectStore('cuentas').index('turno').getAll(turno.id);
  const movimientos = await escritura.objectStore('movimientos').index('turno').getAll(turno.id);
  return esperadoPorForma(
    turno.fondoCent,
    cuentas.filter(({ estado }) => estado === 'cobrada').flatMap(({ pagos }) => pagos),
    movimientos,
  );
}

async function impedimentosPrevios(escritura: Escritura, hayRed: boolean) {
  const { cajaId } = await leerEquipo(escritura);
  const ambientes = (await leerTodos(escritura, 'ambiente'))
    .filter((ambiente) => ambiente.cajaId === cajaId)
    .map(({ id }) => id);
  const mesas = (await leerTodos(escritura, 'mesa'))
    .filter(({ ambienteId }) => ambientes.includes(ambienteId))
    .map(({ id }) => id);
  const cuentasPorCobrar = (
    await escritura.objectStore('cuentas').index('estado').getAll('abierta')
  ).filter(
    ({ nodo, mesaId }) =>
      nodo === null ||
      (mesaId === null ? [null, cajaId].includes(nodo.cajaId) : mesas.includes(mesaId)),
  );
  const colaPendiente = await escritura.objectStore('cola').count();
  const impedimentos: Impedimento[] = [];
  if (cuentasPorCobrar.length > 0) impedimentos.push('ventas_por_cobrar');
  if (hayRed && colaPendiente > 0) impedimentos.push('cola_pendiente');
  return { cuentasPorCobrar, colaPendiente, impedimentos };
}

export const revisarCierre = (puesto: Puesto, hayRed: boolean) =>
  enTransaccion(puesto.base, (escritura) => impedimentosPrevios(escritura, hayRed));

export const declararArqueo = (
  puesto: Puesto,
  usuarioId: number,
  {
    declarado,
    hayRed,
    autorizacion,
  }: { declarado: MontosPorForma; hayRed: boolean; autorizacion?: Autorizacion | undefined },
): Promise<ResultadoDelCierre> =>
  enTransaccion(puesto.base, async (escritura) => {
    const usuario = await exigirPermiso(escritura, usuarioId, 'turno.cerrar');
    const turno = await turnoAbierto(escritura);
    const previos = await impedimentosPrevios(escritura, hayRed);
    const seguirAbierto = (impedimentos: Impedimento[]): ResultadoDelCierre => ({
      ...previos,
      turno,
      impedimentos,
      detalle: null,
    });
    if (previos.impedimentos.length > 0) return seguirAbierto(previos.impedimentos);
    if (turno.declaraciones.length > 0 && autorizacion === undefined) {
      return seguirAbierto(['segunda_declaracion_sin_autorizacion']);
    }

    const detalle = compararArqueo(await esperadoDel(escritura, turno), declarado);
    if (autorizacion) {
      await usarAutorizacion(escritura, puesto, autorizacion, {
        capacidad: 'turno.cerrar_con_faltante',
        objetoId: turno.id,
      });
    }
    const declaradoEn = horaDe(puesto);
    const conDeclaracion: Turno = {
      ...turno,
      declaraciones: [
        ...turno.declaraciones,
        {
          id: crypto.randomUUID(),
          numero: turno.declaraciones.length + 1,
          declaradoPor: usuarioId,
          declaradoEn,
          autorizacionId: autorizacion?.id ?? null,
          detalle,
        },
      ],
    };
    if (faltanteDe(detalle) > usuario.topes.faltanteCent && autorizacion === undefined) {
      await escritura.objectStore('turnos').put(conDeclaracion);
      return {
        ...previos,
        turno: conDeclaracion,
        impedimentos: ['faltante_sin_autorizacion'],
        detalle,
      };
    }

    const cerrado: Turno = {
      ...conDeclaracion,
      estado: 'cerrado_local',
      cerradoPor: usuarioId,
      cerradoEn: declaradoEn,
    };
    await escritura.objectStore('turnos').put(cerrado);
    await encolar(escritura, puesto, {
      tipo: 'turno.cerrar',
      usuarioId,
      dependeDe: aperturaDe(turno),
      datos: {
        turnoId: turno.id,
        cerradoEn: declaradoEn,
        declaraciones: cerrado.declaraciones.map(({ numero: _numero, ...resto }) => resto),
      },
    });
    return { ...previos, turno: cerrado, impedimentos: [], detalle };
  });
