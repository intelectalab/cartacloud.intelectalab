import { enTransaccion, guardarAjuste, leerAjuste, type Escritura } from '../datos/base';
import { ErrorDelPos } from '../datos/error-del-pos';
import type { Autorizacion, Canal, Cuenta, Descuento, Linea, Usuario } from '../datos/tipos';
import { elegirOpciones, gruposDelProducto, precioVigente } from '../dominio/carta';
import { montoDelDescuento, repartir, superaElTope, totalesDe } from '../dominio/totales';
import {
  anotar,
  exigirPermiso,
  horaDe,
  leerEquipo,
  leerTodos,
  leerUno,
  turnoAbierto,
  usarAutorizacion,
  type Puesto,
} from './puesto';

const UNIDAD = 1000;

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
  const previo = await leerAjuste(escritura, 'pedidos');
  const numero = previo?.dia === dia ? previo.numero + 1 : 1;
  await guardarAjuste(escritura, 'pedidos', { dia, numero });
  return numero;
}

async function cuentaPara(
  escritura: Escritura,
  puesto: Puesto,
  usuarioId: number,
  destino: Destino,
): Promise<Cuenta> {
  if ('cuentaId' in destino) return leerCuentaAbierta(escritura, destino.cuentaId);
  const turno = await turnoAbierto(escritura);
  const mesaId = 'mesaId' in destino ? destino.mesaId : null;
  if (mesaId !== null) {
    const [existente] = await cuentasDeMesa(escritura, mesaId);
    if (existente) return existente;
    if (!(await leerUno(escritura, 'mesa', mesaId))) throw new ErrorDelPos('mesa_desconocida');
    await exigirPermiso(escritura, usuarioId, 'mesa.abrir');
  }
  return {
    id: crypto.randomUUID(),
    estado: 'abierta',
    canal: destino.canal,
    mesaId,
    mesasUnidas: [],
    numeroPedido: mesaId === null ? await siguientePedido(escritura, turno.diaOperativo) : null,
    turnoId: turno.id,
    diaOperativo: turno.diaOperativo,
    abiertaEn: horaDe(puesto),
    abiertaPor: usuarioId,
    porCobrarDesde: null,
    lineas: [],
    descuento: null,
    cobradaEn: null,
    pagos: [],
    totalCent: null,
  };
}

const huella = ({ productoId, nombre, precioCent, modificadores, nota }: Linea): string =>
  JSON.stringify([productoId, nombre, precioCent, modificadores, nota]);

const seJunta = (una: Linea, otra: Linea): boolean =>
  una.descuento === null && una.enviadoCocinaEn === null && huella(una) === huella(otra);

const guardar = async (escritura: Escritura, cuenta: Cuenta): Promise<Cuenta> => {
  await escritura.objectStore('cuentas').put(cuenta);
  return cuenta;
};

export const agregarProducto = (
  puesto: Puesto,
  usuarioId: number,
  pedido: {
    destino: Destino;
    productoId: number;
    modificadores: number[];
    nota: string;
    cantidad: number;
  },
): Promise<Cuenta> =>
  enTransaccion(puesto.base, async (escritura) => {
    await exigirPermiso(escritura, usuarioId, 'pedido.tomar');
    const { productoId, cantidad } = pedido;
    if (!Number.isSafeInteger(cantidad) || cantidad < 1) throw new ErrorDelPos('cantidad_invalida');
    const cuenta = await cuentaPara(escritura, puesto, usuarioId, pedido.destino);
    const producto = await leerUno(escritura, 'producto', productoId);
    if (producto === undefined) throw new ErrorDelPos('producto_no_disponible');
    const agotados = await leerTodos(escritura, 'agotado');
    if (agotados.some((agotado) => agotado.productoId === productoId)) {
      throw new ErrorDelPos('producto_agotado', { producto: producto.nombre });
    }
    const { localId } = await leerEquipo(escritura);
    const precioCent = precioVigente(
      { productoId, canal: cuenta.canal, localId },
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
      pedido.modificadores,
    );
    if (modificadores === null) throw new ErrorDelPos('opciones_invalidas');

    const nueva: Linea = {
      id: crypto.randomUUID(),
      productoId,
      nombre: producto.nombre,
      precioCent,
      modificadores,
      nota: pedido.nota.trim(),
      cantidadMil: cantidad * UNIDAD,
      descuento: null,
      afectacionIgv: producto.afectacionIgv,
      areaPreparacionId: producto.areaPreparacionId,
      aplicaIcbper: producto.aplicaIcbper,
      agregadoPor: usuarioId,
      agregadoEn: horaDe(puesto),
      enviadoCocinaEn: null,
    };
    const igual = cuenta.lineas.find((linea) => seJunta(linea, nueva));
    const lineas = igual
      ? cuenta.lineas.map((linea) =>
          linea.id === igual.id
            ? { ...linea, cantidadMil: linea.cantidadMil + nueva.cantidadMil }
            : linea,
        )
      : [...cuenta.lineas, nueva];
    return guardar(escritura, { ...cuenta, lineas, porCobrarDesde: null });
  });

const lineaDe = (cuenta: Cuenta, lineaId: string): Linea => {
  const linea = cuenta.lineas.find(({ id }) => id === lineaId);
  if (linea === undefined) throw new ErrorDelPos('cuenta_no_disponible');
  return linea;
};

const reemplazar = (cuenta: Cuenta, linea: Linea): Cuenta => ({
  ...cuenta,
  lineas: cuenta.lineas.map((actual) => (actual.id === linea.id ? linea : actual)),
});

export const cambiarCantidad = (
  puesto: Puesto,
  usuarioId: number,
  { cuentaId, lineaId, cantidad }: { cuentaId: string; lineaId: string; cantidad: number },
): Promise<Cuenta> =>
  enTransaccion(puesto.base, async (escritura) => {
    await exigirPermiso(escritura, usuarioId, 'pedido.tomar');
    if (!Number.isSafeInteger(cantidad) || cantidad < 1) throw new ErrorDelPos('cantidad_invalida');
    const cuenta = await leerCuentaAbierta(escritura, cuentaId);
    const linea = lineaDe(cuenta, lineaId);
    const cantidadMil = cantidad * UNIDAD;
    if (cantidadMil < linea.cantidadMil) {
      await anotar(escritura, puesto, usuarioId, 'pos.quitar_item', {
        ventaId: cuentaId,
        nombre: linea.nombre,
        antesMil: linea.cantidadMil,
        ahoraMil: cantidadMil,
      });
    }
    return guardar(escritura, {
      ...reemplazar(cuenta, { ...linea, cantidadMil }),
      porCobrarDesde: null,
    });
  });

export const cambiarNota = (
  puesto: Puesto,
  usuarioId: number,
  { cuentaId, lineaId, nota }: { cuentaId: string; lineaId: string; nota: string },
): Promise<Cuenta> =>
  enTransaccion(puesto.base, async (escritura) => {
    await exigirPermiso(escritura, usuarioId, 'pedido.tomar');
    const cuenta = await leerCuentaAbierta(escritura, cuentaId);
    return guardar(
      escritura,
      reemplazar(cuenta, { ...lineaDe(cuenta, lineaId), nota: nota.trim() }),
    );
  });

export const quitarLinea = (
  puesto: Puesto,
  usuarioId: number,
  { cuentaId, lineaId }: { cuentaId: string; lineaId: string },
): Promise<Cuenta> =>
  enTransaccion(puesto.base, async (escritura) => {
    await exigirPermiso(escritura, usuarioId, 'pedido.tomar');
    const cuenta = await leerCuentaAbierta(escritura, cuentaId);
    const linea = lineaDe(cuenta, lineaId);
    const lineas = cuenta.lineas.filter(({ id }) => id !== lineaId);
    await anotar(escritura, puesto, usuarioId, 'pos.quitar_item', {
      ventaId: cuentaId,
      mesaId: cuenta.mesaId,
      numeroPedido: cuenta.numeroPedido,
      nombre: linea.nombre,
      cantidadMil: linea.cantidadMil,
      precioCent: linea.precioCent,
      cuentaVacia: lineas.length === 0,
    });
    return guardar(escritura, {
      ...cuenta,
      lineas,
      estado: lineas.length === 0 ? 'sin_venta' : 'abierta',
      porCobrarDesde: null,
    });
  });

export function revisarDescuentos(cuenta: Cuenta): void {
  const { lineas, brutoCent, descuentoCent } = totalesDe(cuenta);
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

export const descontar = (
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
): Promise<Cuenta> =>
  enTransaccion(puesto.base, async (escritura) => {
    const usuario = await exigirPermiso(escritura, usuarioId, 'pedido.tomar');
    const cuenta = await leerCuentaAbierta(escritura, cuentaId);
    if (autorizacion) {
      await usarAutorizacion(escritura, puesto, autorizacion, {
        capacidad: 'descuento.sobre_tope',
        objetoId: cuentaId,
      });
    }
    const descuento = crearDescuento(tipo, valor, usuario, autorizacion);
    const nueva =
      lineaId === undefined
        ? { ...cuenta, descuento }
        : reemplazar(cuenta, { ...lineaDe(cuenta, lineaId), descuento });
    const { lineas, consumoCent } = totalesDe(nueva);
    const lineaEnCero = lineas.some(
      ({ linea, importeCent }) =>
        linea.id === lineaId && montoDelDescuento(descuento, importeCent) === importeCent,
    );
    const montoExcesivo =
      descuento?.tipo === 'monto' &&
      lineaId === undefined &&
      descuento.valor >= totalesDe({ ...nueva, descuento: null }).consumoCent;
    if (descuento !== null && (consumoCent === 0 || lineaEnCero || montoExcesivo)) {
      throw new ErrorDelPos('descuento_invalido');
    }
    if (descuento !== null) revisarDescuentos(nueva);
    return guardar(escritura, { ...nueva, porCobrarDesde: null });
  });

const partirDescuento = (
  descuento: Descuento | null,
  pesos: [number, number],
): [Descuento | null, Descuento | null] => {
  if (descuento?.tipo !== 'monto') return [descuento, descuento];
  const [queda = 0, sale = 0] = repartir(descuento.valor, pesos);
  const con = (valor: number) => (valor === 0 ? null : { ...descuento, valor });
  return [con(queda), con(sale)];
};

export const dividirPorItem = (
  puesto: Puesto,
  usuarioId: number,
  { cuentaId, lineas }: { cuentaId: string; lineas: { lineaId: string; cantidad: number }[] },
): Promise<[Cuenta, Cuenta]> =>
  enTransaccion(puesto.base, async (escritura) => {
    await exigirPermiso(escritura, usuarioId, 'cuenta.dividir');
    const cuenta = await leerCuentaAbierta(escritura, cuentaId);
    const quedan: Linea[] = [];
    const salen: Linea[] = [];
    for (const linea of cuenta.lineas) {
      const cantidad = lineas.find(({ lineaId }) => lineaId === linea.id)?.cantidad ?? 0;
      const saleMil = cantidad * UNIDAD;
      if (!Number.isSafeInteger(cantidad) || cantidad < 0 || saleMil > linea.cantidadMil) {
        throw new ErrorDelPos('division_invalida');
      }
      const quedaMil = linea.cantidadMil - saleMil;
      if (saleMil === 0) quedan.push(linea);
      else if (quedaMil === 0) salen.push(linea);
      else {
        const [descuentoQueda, descuentoSale] = partirDescuento(linea.descuento, [
          quedaMil,
          saleMil,
        ]);
        quedan.push({ ...linea, cantidadMil: quedaMil, descuento: descuentoQueda });
        salen.push({
          ...linea,
          id: crypto.randomUUID(),
          cantidadMil: saleMil,
          descuento: descuentoSale,
        });
      }
    }
    if (quedan.length === 0 || salen.length === 0) throw new ErrorDelPos('division_invalida');
    const consumo = (partes: Linea[]) => totalesDe({ lineas: partes, descuento: null }).consumoCent;
    const [descuentoQueda, descuentoSale] = partirDescuento(cuenta.descuento, [
      consumo(quedan),
      consumo(salen),
    ]);
    const original = { ...cuenta, lineas: quedan, descuento: descuentoQueda };
    const nueva: Cuenta = {
      ...cuenta,
      id: crypto.randomUUID(),
      lineas: salen,
      descuento: descuentoSale,
      mesasUnidas: [],
      numeroPedido:
        cuenta.numeroPedido === null ? null : await siguientePedido(escritura, cuenta.diaOperativo),
    };
    await anotar(escritura, puesto, usuarioId, 'pos.dividir_cuenta', {
      ventaId: cuentaId,
      nuevaVentaId: nueva.id,
    });
    return [await guardar(escritura, original), await guardar(escritura, nueva)];
  });

export const unir = (puesto: Puesto, usuarioId: number, cuentaIds: string[]): Promise<Cuenta> =>
  enTransaccion(puesto.base, async (escritura) => {
    await exigirPermiso(escritura, usuarioId, 'cuenta.unir');
    const cuentas: { cuenta: Cuenta; numero: number }[] = [];
    for (const id of new Set(cuentaIds)) {
      const cuenta = await leerCuentaAbierta(escritura, id);
      const mesa = cuenta.mesaId === null ? null : await leerUno(escritura, 'mesa', cuenta.mesaId);
      cuentas.push({ cuenta, numero: mesa?.numero ?? cuenta.numeroPedido ?? 0 });
    }
    const [principal, ...otras] = cuentas
      .sort((a, b) => a.numero - b.numero)
      .map(({ cuenta }) => cuenta);
    if (principal === undefined || otras.some(({ canal }) => canal !== principal.canal)) {
      throw new ErrorDelPos('union_invalida');
    }
    if (otras.length === 0) throw new ErrorDelPos('union_invalida');
    if ([principal, ...otras].some(({ descuento }) => descuento !== null)) {
      throw new ErrorDelPos('quitar_descuento');
    }
    const mesas = new Set(
      [principal, ...otras].flatMap(({ mesaId, mesasUnidas }) =>
        mesaId === null ? mesasUnidas : [mesaId, ...mesasUnidas],
      ),
    );
    if (principal.mesaId !== null) mesas.delete(principal.mesaId);
    for (const otra of otras) await guardar(escritura, { ...otra, estado: 'unida', lineas: [] });
    await anotar(escritura, puesto, usuarioId, 'pos.unir_mesas', {
      ventaId: principal.id,
      ventasUnidas: otras.map(({ id }) => id),
    });
    return guardar(escritura, {
      ...principal,
      lineas: [principal, ...otras].flatMap(({ lineas }) => lineas),
      mesasUnidas: [...mesas],
      porCobrarDesde: null,
    });
  });

export const transferir = (
  puesto: Puesto,
  usuarioId: number,
  { cuentaId, mesaId }: { cuentaId: string; mesaId: number },
): Promise<Cuenta> =>
  enTransaccion(puesto.base, async (escritura) => {
    await exigirPermiso(escritura, usuarioId, 'cuenta.transferir');
    const cuenta = await leerCuentaAbierta(escritura, cuentaId);
    if (cuenta.mesaId === null || !(await leerUno(escritura, 'mesa', mesaId))) {
      throw new ErrorDelPos('mesa_desconocida');
    }
    if ((await cuentasDeMesa(escritura, mesaId)).length > 0) throw new ErrorDelPos('mesa_ocupada');
    await anotar(escritura, puesto, usuarioId, 'pos.transferir_cuenta', {
      ventaId: cuentaId,
      deMesaId: cuenta.mesaId,
      aMesaId: mesaId,
    });
    return guardar(escritura, { ...cuenta, mesaId });
  });

export const pedirLaCuenta = (
  puesto: Puesto,
  usuarioId: number,
  cuentaId: string,
): Promise<Cuenta> =>
  enTransaccion(puesto.base, async (escritura) => {
    await exigirPermiso(escritura, usuarioId, 'pedido.tomar');
    const cuenta = await leerCuentaAbierta(escritura, cuentaId);
    return guardar(escritura, { ...cuenta, porCobrarDesde: horaDe(puesto) });
  });
