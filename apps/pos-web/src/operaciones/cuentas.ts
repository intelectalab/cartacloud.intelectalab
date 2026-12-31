import { enTransaccion, guardarAjuste, leerAjuste, type Escritura } from '../datos/base';
import { ErrorDelPos } from '../datos/error-del-pos';
import type {
  Autorizacion,
  Canal,
  Cuenta,
  CuponAplicado,
  Descuento,
  Linea,
  Usuario,
} from '../datos/tipos';
import { elegirOpciones, gruposDelProducto, precioVigente } from '../dominio/carta';
import { diaOperativo } from '../dominio/fechas';
import { cuentaDelPedido, numeroDePedido } from '../dominio/pedidos';
import { montoDelDescuento, repartir, superaElTope, totalesDe } from '../dominio/totales';
import { eleccionDe } from '../dominio/combos';
import { armarCombo, type EleccionDelCombo } from './combos';
import { FallaDelNodo } from '../nodo/cliente';
import type { OperacionEnElNodo } from '../nodo/tipos';
import { ajusteDeCuenta, ajusteDeLinea, enElNodo, lineaParaElNodo } from '../nodo/traductor';
import {
  anotar,
  exigirPermiso,
  horaDe,
  leerEquipo,
  leerLugar,
  leerTodos,
  leerUno,
  turnoAbierto,
  usarAutorizacion,
  type Anotacion,
  type NodoCompartido,
  type Puesto,
} from './puesto';

export const UNIDAD = 1000;

export type Destino =
  { cuentaId: string } | { canal: 'salon'; mesaId: number } | { canal: Exclude<Canal, 'salon'> };

export async function leerCuentaAbierta(escritura: Escritura, id: string): Promise<Cuenta> {
  const cuenta = await escritura.objectStore('cuentas').get(id);
  if (cuenta?.estado !== 'abierta') throw new ErrorDelPos('cuenta_no_disponible');
  return cuenta;
}

const cuentasDeMesa = async (escritura: Escritura, mesaId: number): Promise<Cuenta[]> =>
  (await escritura.objectStore('cuentas').index('estado').getAll('abierta')).filter(
    (cuenta) => cuenta.mesaId === mesaId,
  );

async function siguientePedido(escritura: Escritura, dia: string): Promise<number> {
  const { cajaId } = await leerEquipo(escritura);
  const orden = cajaId === null ? 1 : ((await leerUno(escritura, 'caja', cajaId))?.orden ?? 1);
  const nodo = await leerAjuste(escritura, 'nodo');
  const previo = await leerAjuste(escritura, 'pedidos');
  const subidos = (await leerTodos(escritura, 'pedido_del_dia'))
    .filter(({ diaOperativo }) => diaOperativo === dia)
    .map(({ numero }) => cuentaDelPedido(numero));
  const numero = Math.max(previo?.dia === dia ? previo.numero : 0, ...subidos) + 1;
  await guardarAjuste(escritura, 'pedidos', { dia, numero });
  return numeroDePedido(nodo === undefined ? orden : orden + 1, numero);
}

interface Cambio {
  cuentas: [Cuenta, ...Cuenta[]];
  enElNodo: OperacionEnElNodo;
  anotacion?: Anotacion;
}

export function nodoDe(puesto: Puesto): NodoCompartido {
  if (!puesto.nodo?.configurado) throw new ErrorDelPos('sin_nodo');
  if (!puesto.nodo.conectado) throw new ErrorDelPos('nodo_caido');
  return puesto.nodo;
}

const soltarSiEsMia = async (puesto: Puesto, usuarioId: number, cuentaId: string) => {
  const cuenta = await puesto.base.get('cuentas', cuentaId);
  const enCobro = cuenta?.nodo?.enCobro;
  if (!enCobro) return;
  const { dispositivoId } = await leerEquipo(puesto.base);
  if (enCobro.dispositivoId !== dispositivoId) return;
  await nodoDe(puesto).operar(usuarioId, cuentaId, { tipo: 'soltar_cobro', datos: {} });
};

export async function cambiar(
  puesto: Puesto,
  usuarioId: number,
  cuentaId: string,
  capacidad: string,
  calcular: (cuenta: Cuenta, escritura: Escritura, usuario: Usuario) => Cambio | Promise<Cambio>,
): Promise<[Cuenta, ...Cuenta[]]> {
  await soltarSiEsMia(puesto, usuarioId, cuentaId);
  const { cambio, compartida } = await enTransaccion(puesto.base, async (escritura) => {
    const usuario = await exigirPermiso(escritura, usuarioId, capacidad);
    const cuenta = await leerCuentaAbierta(escritura, cuentaId);
    const calculado = await calcular(cuenta, escritura, usuario);
    if (cuenta.nodo !== null) {
      nodoDe(puesto);
      return { cambio: calculado, compartida: true };
    }
    if (calculado.anotacion) {
      const { accion, detalle } = calculado.anotacion;
      await anotar(escritura, puesto, usuarioId, accion, detalle);
    }
    for (const nueva of calculado.cuentas) await guardarCuenta(escritura, nueva);
    return { cambio: calculado, compartida: false };
  });
  return compartida
    ? nodoDe(puesto).operar(usuarioId, cuentaId, cambio.enElNodo, cambio.anotacion)
    : cambio.cuentas;
}

const versionDe = ({ nodo }: Cuenta): number => nodo?.version ?? 0;

export function exigirSinEnviar(linea: Linea): void {
  if (linea.tanda !== null) throw new ErrorDelPos('plato_enviado');
}

export function exigirEntera(cuenta: Cuenta, { id, parteDe }: Linea): void {
  if (parteDe !== null || cuenta.lineas.some((otra) => otra.parteDe === id)) {
    throw new ErrorDelPos('quitar_cortesia');
  }
}

async function diaDeHoy(escritura: Escritura, puesto: Puesto): Promise<string> {
  const { empresa, local } = await leerLugar(escritura);
  return diaOperativo(new Date(puesto.ahora()), empresa.zonaHoraria, local.horaCorte);
}

async function cuentaPara(
  escritura: Escritura,
  puesto: Puesto,
  usuarioId: number,
  destino: Destino,
): Promise<{ cuenta: Cuenta; esNueva: boolean }> {
  if ('cuentaId' in destino) {
    return { cuenta: await leerCuentaAbierta(escritura, destino.cuentaId), esNueva: false };
  }
  const { cajaId } = await leerEquipo(escritura);
  const turno = cajaId === null ? null : await turnoAbierto(escritura);
  const mesaId = 'mesaId' in destino ? destino.mesaId : null;
  if (mesaId !== null) {
    const [existente] = await cuentasDeMesa(escritura, mesaId);
    if (existente) return { cuenta: existente, esNueva: false };
    if (!(await leerUno(escritura, 'mesa', mesaId))) throw new ErrorDelPos('mesa_desconocida');
    await exigirPermiso(escritura, usuarioId, 'mesa.abrir');
  }
  const compartida = puesto.nodo?.conectado === true;
  if (!compartida && (cajaId === null || (puesto.nodo?.configurado && mesaId !== null))) {
    throw new ErrorDelPos(puesto.nodo?.configurado ? 'nodo_caido' : 'sin_nodo');
  }
  const dia = turno?.diaOperativo ?? (await diaDeHoy(escritura, puesto));
  const cuenta: Cuenta = {
    id: crypto.randomUUID(),
    estado: 'abierta',
    canal: destino.canal,
    mesaId,
    mesasUnidas: [],
    numeroPedido: compartida || mesaId !== null ? null : await siguientePedido(escritura, dia),
    turnoId: turno?.id ?? '',
    diaOperativo: dia,
    abiertaEn: horaDe(puesto),
    abiertaPor: usuarioId,
    porCobrarDesde: null,
    lineas: [],
    descuento: null,
    cobradaEn: null,
    pagos: [],
    totalCent: null,
    operacionUuid: null,
    anulacion: null,
    nodo: compartida ? { version: 0, cajaId, enCobro: null } : null,
    anuladas: [],
    platosAnulados: [],
    autorizaciones: [],
    cupones: [],
  };
  return { cuenta, esNueva: true };
}

const huella = (linea: Linea): string =>
  JSON.stringify([
    linea.productoId,
    linea.nombre,
    linea.precioCent,
    linea.nota,
    ...eleccionDe(linea),
  ]);

const seJunta = (una: Linea, otra: Linea): boolean =>
  una.descuento === null &&
  una.cortesia === null &&
  una.tanda === null &&
  huella(una) === huella(otra);

export const guardarCuenta = async (escritura: Escritura, cuenta: Cuenta): Promise<Cuenta> => {
  await escritura.objectStore('cuentas').put(cuenta);
  return cuenta;
};

export interface PlatoPedido {
  destino: Destino;
  productoId: number;
  modificadores: number[];
  nota: string;
  cantidad: number;
  componentes?: EleccionDelCombo[];
}

export async function agregarProducto(
  puesto: Puesto,
  usuarioId: number,
  pedido: PlatoPedido,
): Promise<Cuenta> {
  try {
    return await agregar(puesto, usuarioId, pedido);
  } catch (motivo) {
    if (motivo instanceof FallaDelNodo && motivo.codigo === 'cuenta_cambio') {
      return agregar(puesto, usuarioId, pedido);
    }
    throw motivo;
  }
}

async function agregar(puesto: Puesto, usuarioId: number, pedido: PlatoPedido): Promise<Cuenta> {
  if ('cuentaId' in pedido.destino) {
    await soltarSiEsMia(puesto, usuarioId, pedido.destino.cuentaId);
  }
  const { cuenta, enElNodo } = await enTransaccion(puesto.base, async (escritura) => {
    await exigirPermiso(escritura, usuarioId, 'pedido.tomar');
    const { cantidad } = pedido;
    if (!Number.isSafeInteger(cantidad) || cantidad < 1) throw new ErrorDelPos('cantidad_invalida');
    const { cuenta: previa, esNueva } = await cuentaPara(
      escritura,
      puesto,
      usuarioId,
      pedido.destino,
    );
    const nueva = await lineaNueva(escritura, puesto, usuarioId, previa, pedido);
    const igual = previa.lineas.find((linea) => seJunta(linea, nueva));
    const cantidadMil = (igual?.cantidadMil ?? 0) + nueva.cantidadMil;
    const actualizada: Cuenta = {
      ...previa,
      lineas: igual
        ? previa.lineas.map((linea) => (linea === igual ? { ...linea, cantidadMil } : linea))
        : [...previa.lineas, nueva],
      porCobrarDesde: null,
    };
    if (previa.nodo === null) {
      return { cuenta: await guardarCuenta(escritura, actualizada), enElNodo: null };
    }
    const { cajaId } = await leerEquipo(escritura);
    const lineas = [lineaParaElNodo(nueva, cajaId)];
    const operacion: OperacionEnElNodo = esNueva
      ? {
          tipo: 'abrir_cuenta',
          datos: {
            canal: previa.canal,
            mesa_id: previa.mesaId,
            dia_operativo: previa.diaOperativo,
            lineas,
          },
        }
      : igual
        ? {
            tipo: 'cambiar_linea',
            datos: { version: previa.nodo.version, linea_id: igual.id, cantidad_mil: cantidadMil },
          }
        : { tipo: 'agregar_linea', datos: { lineas } };
    return { cuenta: actualizada, enElNodo: operacion };
  });
  if (enElNodo === null) return cuenta;
  return (await nodoDe(puesto).operar(usuarioId, cuenta.id, enElNodo))[0];
}

async function lineaNueva(
  escritura: Escritura,
  puesto: Puesto,
  usuarioId: number,
  { canal }: Cuenta,
  { productoId, modificadores: elegidos, nota, cantidad, componentes }: PlatoPedido,
): Promise<Linea> {
  const producto = await leerUno(escritura, 'producto', productoId);
  if (producto === undefined) throw new ErrorDelPos('producto_no_disponible');
  const agotados = await leerTodos(escritura, 'agotado');
  if (agotados.some((agotado) => agotado.productoId === productoId)) {
    throw new ErrorDelPos('producto_agotado', { producto: producto.nombre });
  }
  const { localId } = await leerEquipo(escritura);
  const precioCent = precioVigente(
    { productoId, canal, localId },
    await leerTodos(escritura, 'lista_precio'),
    await leerTodos(escritura, 'precio'),
    puesto.ahora(),
  );
  if (precioCent === null) {
    throw new ErrorDelPos('producto_sin_precio', { producto: producto.nombre });
  }
  const modificadores = elegirOpciones(
    gruposDelProducto(
      productoId,
      await leerTodos(escritura, 'producto_modificador_grupo'),
      await leerTodos(escritura, 'modificador_grupo'),
      await leerTodos(escritura, 'modificador'),
    ),
    elegidos,
  );
  if (modificadores === null) throw new ErrorDelPos('opciones_invalidas');
  const combo =
    producto.tipo === 'combo' ? await armarCombo(escritura, productoId, componentes) : null;
  return {
    id: crypto.randomUUID(),
    productoId,
    nombre: producto.nombre,
    precioCent,
    modificadores: [...modificadores, ...(combo?.modificadores ?? [])],
    componentes: combo?.componentes ?? [],
    nota: nota.trim(),
    cantidadMil: cantidad * UNIDAD,
    descuento: null,
    cortesia: null,
    afectacionIgv: producto.afectacionIgv,
    areaPreparacionId:
      producto.areaPreparacionId ??
      combo?.componentes.find(({ areaPreparacionId }) => areaPreparacionId !== null)
        ?.areaPreparacionId ??
      null,
    aplicaIcbper: producto.aplicaIcbper,
    agregadoPor: usuarioId,
    agregadoEn: horaDe(puesto),
    enviadoCocinaEn: null,
    tanda: null,
    parteDe: null,
    autorizaciones: [],
  };
}

export const lineaDe = (cuenta: Cuenta, lineaId: string): Linea => {
  const linea = cuenta.lineas.find(({ id }) => id === lineaId);
  if (linea === undefined) throw new ErrorDelPos('cuenta_no_disponible');
  return linea;
};

export const reemplazar = (cuenta: Cuenta, linea: Linea): Cuenta => ({
  ...cuenta,
  lineas: cuenta.lineas.map((actual) => (actual.id === linea.id ? linea : actual)),
});

export const cambiarCantidad = async (
  puesto: Puesto,
  usuarioId: number,
  { cuentaId, lineaId, cantidad }: { cuentaId: string; lineaId: string; cantidad: number },
): Promise<Cuenta> => {
  if (!Number.isSafeInteger(cantidad) || cantidad < 1) throw new ErrorDelPos('cantidad_invalida');
  const cantidadMil = cantidad * UNIDAD;
  const [cuenta] = await cambiar(puesto, usuarioId, cuentaId, 'pedido.tomar', (previa) => {
    const linea = lineaDe(previa, lineaId);
    exigirSinEnviar(linea);
    exigirEntera(previa, linea);
    return {
      cuentas: [{ ...reemplazar(previa, { ...linea, cantidadMil }), porCobrarDesde: null }],
      enElNodo: {
        tipo: 'cambiar_linea',
        datos: { version: versionDe(previa), linea_id: lineaId, cantidad_mil: cantidadMil },
      },
      ...(cantidadMil < linea.cantidadMil
        ? {
            anotacion: {
              accion: 'pos.quitar_item',
              detalle: {
                ventaId: cuentaId,
                nombre: linea.nombre,
                antesMil: linea.cantidadMil,
                ahoraMil: cantidadMil,
              },
            },
          }
        : {}),
    };
  });
  return cuenta;
};

export const cambiarNota = async (
  puesto: Puesto,
  usuarioId: number,
  { cuentaId, lineaId, nota }: { cuentaId: string; lineaId: string; nota: string },
): Promise<Cuenta> => {
  const [cuenta] = await cambiar(puesto, usuarioId, cuentaId, 'pedido.tomar', (previa) => {
    const linea = lineaDe(previa, lineaId);
    exigirSinEnviar(linea);
    return {
      cuentas: [reemplazar(previa, { ...linea, nota: nota.trim() })],
      enElNodo: {
        tipo: 'cambiar_linea',
        datos: { version: versionDe(previa), linea_id: enElNodo(linea), nota: nota.trim() },
      },
    };
  });
  return cuenta;
};

export const quitarLinea = async (
  puesto: Puesto,
  usuarioId: number,
  { cuentaId, lineaId }: { cuentaId: string; lineaId: string },
): Promise<Cuenta> => {
  const [cuenta] = await cambiar(puesto, usuarioId, cuentaId, 'pedido.tomar', (previa) => {
    const linea = lineaDe(previa, lineaId);
    exigirSinEnviar(linea);
    exigirEntera(previa, linea);
    const lineas = previa.lineas.filter(({ id }) => id !== lineaId);
    return {
      cuentas: [
        {
          ...previa,
          lineas,
          estado: lineas.length === 0 ? 'sin_venta' : 'abierta',
          porCobrarDesde: null,
        },
      ],
      enElNodo: { tipo: 'quitar_linea', datos: { linea_id: lineaId } },
      anotacion: {
        accion: 'pos.quitar_item',
        detalle: {
          ventaId: cuentaId,
          mesaId: previa.mesaId,
          numeroPedido: previa.numeroPedido,
          nombre: linea.nombre,
          cantidadMil: linea.cantidadMil,
          precioCent: linea.precioCent,
          cuentaVacia: lineas.length === 0,
        },
      },
    };
  });
  return cuenta;
};

export function revisarDescuentos(cuenta: Cuenta): void {
  const { lineas, brutoCent, descuentoCent } = totalesDe({
    ...cuenta,
    lineas: cuenta.lineas.filter(({ cortesia }) => cortesia === null),
  });
  const excede = (descuento: Descuento | null, montoCent: number, importeCent: number): boolean =>
    descuento !== null &&
    descuento.autorizacionId === null &&
    ((descuento.tipo === 'porcentaje' && descuento.valor > descuento.topeBp) ||
      superaElTope(montoCent, importeCent, descuento.topeBp));
  const enLinea = lineas.some(({ linea, importeCent }) =>
    excede(linea.descuento, montoDelDescuento(linea.descuento, importeCent), importeCent),
  );
  if (enLinea || excede(cuenta.descuento, descuentoCent, brutoCent)) {
    throw new ErrorDelPos('descuento_sobre_tope');
  }
}

function crearDescuento(
  tipo: Descuento['tipo'],
  valor: number,
  usuario: Usuario,
  autorizacion: Autorizacion | undefined,
): Descuento | null {
  if (!Number.isSafeInteger(valor) || valor < 0) throw new ErrorDelPos('descuento_invalido');
  return valor === 0
    ? null
    : {
        tipo,
        valor,
        topeBp: usuario.topes.descuentoBp,
        aplicadoPor: usuario.id,
        autorizacionId: autorizacion?.id ?? null,
      };
}

export const ajustarLinea = (cuenta: Cuenta, linea: Linea): OperacionEnElNodo => ({
  tipo: 'descontar',
  datos: {
    version: versionDe(cuenta),
    linea_id: enElNodo(linea),
    descuento: ajusteDeLinea(linea),
  },
});

export const descontar = async (
  puesto: Puesto,
  usuarioId: number,
  {
    cuentaId,
    lineaId,
    tipo,
    valor,
    autorizacion,
  }: {
    cuentaId: string;
    lineaId?: string | undefined;
    tipo: Descuento['tipo'];
    valor: number;
    autorizacion?: Autorizacion | undefined;
  },
): Promise<Cuenta> => {
  const calcular = async (
    cuenta: Cuenta,
    escritura: Escritura,
    usuario: Usuario,
  ): Promise<Cambio> => {
    if (autorizacion) {
      await usarAutorizacion(escritura, puesto, autorizacion, {
        capacidad: 'descuento.sobre_tope',
        objetoId: cuentaId,
      });
    }
    const descuento = crearDescuento(tipo, valor, usuario, autorizacion);
    const elegida = lineaId === undefined ? null : lineaDe(cuenta, lineaId);
    if (elegida !== null) exigirEntera(cuenta, elegida);
    if (descuento !== null && elegida !== null && elegida.cortesia !== null) {
      throw new ErrorDelPos('descuento_invalido');
    }
    const permisos = autorizacion ? [autorizacion] : [];
    const linea = elegida && {
      ...elegida,
      descuento,
      autorizaciones: [...elegida.autorizaciones, ...permisos],
    };
    const nueva =
      linea === null
        ? { ...cuenta, descuento, autorizaciones: [...cuenta.autorizaciones, ...permisos] }
        : reemplazar(cuenta, linea);
    const { lineas, consumoCent } = totalesDe(nueva);
    const lineaEnCero = lineas.some(
      ({ linea: { id }, importeCent }) =>
        id === lineaId && montoDelDescuento(descuento, importeCent) === importeCent,
    );
    const montoExcesivo =
      descuento?.tipo === 'monto' &&
      lineaId === undefined &&
      descuento.valor >= totalesDe({ ...nueva, descuento: null }).consumoCent;
    if (descuento !== null && (consumoCent === 0 || lineaEnCero || montoExcesivo)) {
      throw new ErrorDelPos('descuento_invalido');
    }
    if (descuento !== null) revisarDescuentos(nueva);
    return {
      cuentas: [{ ...nueva, porCobrarDesde: null }],
      enElNodo:
        linea === null
          ? {
              tipo: 'descontar',
              datos: { version: versionDe(cuenta), descuento: ajusteDeCuenta(nueva) },
            }
          : ajustarLinea(cuenta, linea),
    };
  };
  const [cuenta] = await cambiar(puesto, usuarioId, cuentaId, 'pedido.tomar', calcular);
  return cuenta;
};

export const cambiarCupones = async (
  puesto: Puesto,
  usuarioId: number,
  cuentaId: string,
  elegir: (cupones: CuponAplicado[]) => CuponAplicado[],
): Promise<Cuenta> => {
  const [cuenta] = await cambiar(puesto, usuarioId, cuentaId, 'pedido.tomar', (previa) => {
    const nueva: Cuenta = { ...previa, cupones: elegir(previa.cupones), porCobrarDesde: null };
    return {
      cuentas: [nueva],
      enElNodo: {
        tipo: 'descontar',
        datos: { version: versionDe(previa), descuento: ajusteDeCuenta(nueva) },
      },
    };
  });
  return cuenta;
};

const partirDescuento = (
  descuento: Descuento | null,
  pesos: [number, number],
): [Descuento | null, Descuento | null] => {
  if (descuento?.tipo !== 'monto') return [descuento, descuento];
  const [queda = 0, sale = 0] = repartir(descuento.valor, pesos);
  const con = (valor: number) => (valor === 0 ? null : { ...descuento, valor });
  return [con(queda), con(sale)];
};

export const dividirPorItem = async (
  puesto: Puesto,
  usuarioId: number,
  { cuentaId, lineas }: { cuentaId: string; lineas: { lineaId: string; cantidad: number }[] },
): Promise<[Cuenta, Cuenta]> => {
  const [original, nueva] = await cambiar(
    puesto,
    usuarioId,
    cuentaId,
    'cuenta.dividir',
    async (cuenta, escritura) => {
      const quedan: Linea[] = [];
      const salen: Linea[] = [];
      const partes: Record<string, unknown>[] = [];
      for (const linea of cuenta.lineas) {
        const cantidad = lineas.find(({ lineaId }) => lineaId === linea.id)?.cantidad ?? 0;
        const saleMil = cantidad * UNIDAD;
        if (!Number.isSafeInteger(cantidad) || cantidad < 0 || saleMil > linea.cantidadMil) {
          throw new ErrorDelPos('division_invalida');
        }
        if (saleMil === 0) {
          quedan.push(linea);
          continue;
        }
        exigirEntera(cuenta, linea);
        const quedaMil = linea.cantidadMil - saleMil;
        const [descuentoQueda, descuentoSale] = partirDescuento(linea.descuento, [
          quedaMil,
          saleMil,
        ]);
        const queda = { ...linea, cantidadMil: quedaMil, descuento: descuentoQueda };
        const sale = {
          ...linea,
          id: quedaMil === 0 ? linea.id : crypto.randomUUID(),
          cantidadMil: saleMil,
          descuento: descuentoSale,
        };
        if (quedaMil > 0) quedan.push(queda);
        salen.push(sale);
        partes.push({
          linea_id: linea.id,
          cantidad_mil: saleMil,
          nueva_linea_id: quedaMil === 0 ? crypto.randomUUID() : sale.id,
          descuento_queda: ajusteDeLinea(queda),
          descuento_sale: ajusteDeLinea(sale),
        });
      }
      if (quedan.length === 0 || salen.length === 0) throw new ErrorDelPos('division_invalida');
      const consumo = (algunas: Linea[]) =>
        totalesDe({ lineas: algunas, descuento: null }).consumoCent;
      const [descuentoQueda, descuentoSale] = partirDescuento(cuenta.descuento, [
        consumo(quedan),
        consumo(salen),
      ]);
      const propia = { ...cuenta, lineas: quedan, descuento: descuentoQueda };
      const otra: Cuenta = {
        ...cuenta,
        id: crypto.randomUUID(),
        lineas: salen,
        descuento: descuentoSale,
        mesasUnidas: [],
        anuladas: [],
        platosAnulados: [],
        cupones: [],
        numeroPedido:
          cuenta.numeroPedido === null || cuenta.nodo !== null
            ? null
            : await siguientePedido(escritura, cuenta.diaOperativo),
      };
      return {
        cuentas: [propia, otra],
        enElNodo: {
          tipo: 'dividir',
          datos: {
            version: versionDe(cuenta),
            nueva_venta_id: otra.id,
            lineas: partes,
            descuento_queda: ajusteDeCuenta(propia),
            descuento_sale: ajusteDeCuenta(otra),
          },
        },
        anotacion: {
          accion: 'pos.dividir_cuenta',
          detalle: { ventaId: cuentaId, nuevaVentaId: otra.id },
        },
      };
    },
  );
  if (nueva === undefined) throw new ErrorDelPos('division_invalida');
  return [original, nueva];
};

async function ordenarParaUnir(
  escritura: Escritura,
  cuentaIds: readonly string[],
): Promise<{ principal: Cuenta; otras: Cuenta[] }> {
  const cuentas: { cuenta: Cuenta; numero: number }[] = [];
  for (const id of new Set(cuentaIds)) {
    const cuenta = await leerCuentaAbierta(escritura, id);
    const mesa = cuenta.mesaId === null ? null : await leerUno(escritura, 'mesa', cuenta.mesaId);
    cuentas.push({ cuenta, numero: mesa?.numero ?? cuenta.numeroPedido ?? 0 });
  }
  const [principal, ...otras] = cuentas
    .sort((a, b) => a.numero - b.numero)
    .map(({ cuenta }) => cuenta);
  if (
    principal === undefined ||
    otras.length === 0 ||
    otras.some(
      ({ canal, nodo }) =>
        canal !== principal.canal || (nodo === null) !== (principal.nodo === null),
    )
  ) {
    throw new ErrorDelPos('union_invalida');
  }
  if (
    [principal, ...otras].some(({ descuento, cupones }) => descuento !== null || cupones.length > 0)
  ) {
    throw new ErrorDelPos('quitar_descuento');
  }
  return { principal, otras };
}

export const unir = async (
  puesto: Puesto,
  usuarioId: number,
  cuentaIds: string[],
): Promise<Cuenta> => {
  for (const id of cuentaIds) await soltarSiEsMia(puesto, usuarioId, id);
  const { principal } = await enTransaccion(puesto.base, (escritura) =>
    ordenarParaUnir(escritura, cuentaIds),
  );
  const [unida] = await cambiar(
    puesto,
    usuarioId,
    principal.id,
    'cuenta.unir',
    async (cuenta, escritura) => {
      const { otras } = await ordenarParaUnir(escritura, cuentaIds);
      const todas = [cuenta, ...otras];
      const mesas = new Set(
        todas.flatMap(({ mesaId, mesasUnidas }) =>
          mesaId === null ? mesasUnidas : [mesaId, ...mesasUnidas],
        ),
      );
      if (cuenta.mesaId !== null) mesas.delete(cuenta.mesaId);
      return {
        cuentas: [
          {
            ...cuenta,
            lineas: todas.flatMap(({ lineas }) => lineas),
            mesasUnidas: [...mesas],
            porCobrarDesde: null,
          },
          ...otras.map((otra): Cuenta => ({ ...otra, estado: 'unida', lineas: [] })),
        ],
        enElNodo: {
          tipo: 'unir_mesas',
          datos: {
            version: versionDe(cuenta),
            cuentas: otras.map((otra) => ({ venta_id: otra.id, version: versionDe(otra) })),
          },
        },
        anotacion: {
          accion: 'pos.unir_mesas',
          detalle: { ventaId: cuenta.id, ventasUnidas: otras.map(({ id }) => id) },
        },
      };
    },
  );
  return unida;
};

export const transferir = async (
  puesto: Puesto,
  usuarioId: number,
  { cuentaId, mesaId }: { cuentaId: string; mesaId: number },
): Promise<Cuenta> => {
  const [movida] = await cambiar(
    puesto,
    usuarioId,
    cuentaId,
    'cuenta.transferir',
    async (cuenta, escritura) => {
      if (cuenta.mesaId === null || !(await leerUno(escritura, 'mesa', mesaId))) {
        throw new ErrorDelPos('mesa_desconocida');
      }
      if ((await cuentasDeMesa(escritura, mesaId)).length > 0) {
        throw new ErrorDelPos('mesa_ocupada');
      }
      return {
        cuentas: [{ ...cuenta, mesaId }],
        enElNodo: { tipo: 'transferir', datos: { mesa_id: mesaId } },
        anotacion: {
          accion: 'pos.transferir_cuenta',
          detalle: { ventaId: cuentaId, deMesaId: cuenta.mesaId, aMesaId: mesaId },
        },
      };
    },
  );
  return movida;
};

export const pedirLaCuenta = async (
  puesto: Puesto,
  usuarioId: number,
  cuentaId: string,
): Promise<Cuenta> => {
  const [pedida] = await cambiar(puesto, usuarioId, cuentaId, 'pedido.tomar', (cuenta) => ({
    cuentas: [{ ...cuenta, porCobrarDesde: horaDe(puesto) }],
    enElNodo: { tipo: 'pedir_precuenta', datos: {} },
  }));
  return pedida;
};
