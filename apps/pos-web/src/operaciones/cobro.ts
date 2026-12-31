import { sumar } from '@cartacloud/dominio-ts';
import { enTransaccion, guardarAjuste, leerAjuste, type Escritura } from '../datos/base';
import { ErrorDelPos } from '../datos/error-del-pos';
import type {
  ClienteDelComprobante,
  Comprobante,
  Cuenta,
  Linea,
  Pago,
  TipoDeComprobante,
} from '../datos/tipos';
import { calcularCobro, type PagoPedido } from '../dominio/caja';
import {
  comprobantesDe,
  partesIguales,
  valorizar,
  type CuentaValorizada,
  type ParteDeComprobante,
} from '../dominio/cuenta-por-cobrar';
import { eleccionConIds } from '../dominio/combos';
import { ofertasDe } from '../dominio/promociones';
import { gastarTarjetas, huellasDe } from './tarjetas';
import { problemaDelCliente } from '../dominio/documentos';
import { fechaEn } from '../dominio/fechas';
import { montoPorBolsa, tasaVigente } from '../dominio/impuestos';
import { calcularConTasa, precioConOpciones } from '../dominio/totales';
import { enElNodo } from '../nodo/traductor';
import { tomarParaCobro } from './cocina';
import { leerCuentaAbierta, revisarDescuentos } from './cuentas';
import {
  aperturaDe,
  encolar,
  exigirPermiso,
  leerEquipo,
  leerLugar,
  leerTodos,
  registrarAutorizacion,
  revisarReloj,
  turnoAbierto,
  type Puesto,
} from './puesto';

export interface ParteDelCobro {
  tipo: TipoDeComprobante;
  cliente: ClienteDelComprobante | null;
  pagos: PagoPedido[];
  recibidoCent: number | null;
}

export interface CobroHecho {
  cuenta: Cuenta;
  comprobantes: Comprobante[];
  vueltoCent: number;
}

const DEPENDENCIAS = 20;
const TERMINACION = 4;
const PUEDE_EMITIR = ['prueba', 'activa', 'en_gracia'];

export async function numerar(
  escritura: Escritura,
  tipo: string,
  ahora: number,
  modificaTipo: string | null = null,
): Promise<{ serie: string; correlativo: number }> {
  const almacen = escritura.objectStore('series');
  const serie = (await almacen.getAll()).find(
    (candidata) =>
      candidata.tipo === tipo &&
      candidata.estado === 'activa' &&
      (candidata.modificaTipo ?? null) === modificaTipo,
  );
  if (serie === undefined) throw new ErrorDelPos('sin_serie');
  if (serie.ultimaEmision !== null && ahora < Date.parse(serie.ultimaEmision)) {
    throw new ErrorDelPos('reloj_retrocede');
  }
  const correlativo = serie.ultimoCorrelativo + 1;
  await almacen.put({
    ...serie,
    ultimoCorrelativo: correlativo,
    ultimaEmision: new Date(ahora).toISOString(),
  });
  return { serie: serie.serie, correlativo };
}

function conVuelto(
  pagos: readonly PagoPedido[],
  recibidoCent: number | null,
  vueltoCent: number,
): Pago[] {
  const conEfectivo = pagos.findIndex(({ forma }) => forma === 'efectivo');
  return pagos.map(({ tarjeta, ...pago }, i) => ({
    ...pago,
    ...(tarjeta ? { referencia: tarjeta.codigo.slice(-TERMINACION) } : {}),
    id: crypto.randomUUID(),
    recibidoCent: i === conEfectivo ? recibidoCent : null,
    vueltoCent: i === conEfectivo ? vueltoCent : null,
  }));
}

const lineasDeLaVenta = (cuenta: Cuenta, { lineas, lineasDeVenta }: CuentaValorizada) =>
  lineas.map(({ linea }, i) => {
    const { descripcion: _descripcion, ...importes } = lineasDeVenta[i] ?? { descripcion: '' };
    return {
      id: linea.id,
      productoId: linea.productoId,
      nombre: linea.nombre,
      ...importes,
      areaPreparacionId: linea.areaPreparacionId,
      ...eleccionConIds(linea),
      esCortesia: linea.cortesia !== null,
      cortesiaCausa: linea.cortesia?.causa ?? null,
      autorizacionId:
        linea.cortesia === null
          ? (linea.descuento?.autorizacionId ?? cuenta.descuento?.autorizacionId ?? null)
          : linea.cortesia.autorizacionId,
      agregadoPor: linea.agregadoPor,
      agregadoEn: linea.agregadoEn,
      tanda: linea.tanda,
      enviadoCocinaEn: linea.enviadoCocinaEn,
    };
  });

function lineasAnuladas({ anuladas, platosAnulados }: Cuenta, tasaBp: number) {
  const horaDeAnular = ({ id }: Linea) =>
    platosAnulados.findLast(({ lineaId }) => lineaId === id)?.ocurridoEn ?? null;
  return anuladas.map((linea) => {
    const { cantidadMil, afectacionIgv } = linea;
    const { descripcion: _descripcion, ...importes } = calcularConTasa(
      linea.nombre,
      { precioUnitCent: precioConOpciones(linea), cantidadMil, descuentoCent: 0, afectacionIgv },
      tasaBp,
    );
    return {
      id: linea.id,
      productoId: linea.productoId,
      nombre: linea.nombre,
      ...importes,
      areaPreparacionId: linea.areaPreparacionId,
      ...eleccionConIds(linea),
      agregadoPor: linea.agregadoPor,
      agregadoEn: linea.agregadoEn,
      tanda: linea.tanda,
      enviadoCocinaEn: linea.enviadoCocinaEn,
      anuladoEn: horaDeAnular(linea),
    };
  });
}

async function subirAutorizaciones(
  escritura: Escritura,
  puesto: Puesto,
  { lineas, anuladas, autorizaciones, platosAnulados }: Cuenta,
): Promise<string[]> {
  const subidas: string[] = [];
  const todas = [
    ...autorizaciones,
    ...[...lineas, ...anuladas].flatMap((una) => una.autorizaciones),
    ...platosAnulados.flatMap(({ autorizacion }) => autorizacion ?? []),
  ];
  for (const autorizacion of todas) {
    const operacion = await registrarAutorizacion(escritura, puesto, autorizacion);
    if (operacion !== null) subidas.push(operacion);
  }
  return subidas;
}

async function subirPlatosAnulados(
  escritura: Escritura,
  puesto: Puesto,
  { id: ventaId, lineas, anuladas, platosAnulados }: Cuenta,
  dependeDe: string[],
): Promise<void> {
  const presentes = new Set([...lineas, ...anuladas].map(enElNodo));
  for (const { usuarioId, autorizacion: _permiso, ...datos } of platosAnulados) {
    if (!presentes.has(datos.lineaId)) continue;
    await encolar(escritura, puesto, {
      tipo: 'item.anular',
      usuarioId,
      dependeDe,
      datos: { ventaId, despuesDeEnviar: true, ...datos },
    });
  }
}

export async function cobrar(
  puesto: Puesto,
  usuarioId: number,
  pedido: { cuentaId: string; bolsas: number; partes: ParteDelCobro[] },
): Promise<CobroHecho> {
  const { cajaId, dispositivoId } = await leerEquipo(puesto.base);
  if (cajaId === null) throw new ErrorDelPos('solo_en_caja');
  const enCobro = (await puesto.base.get('cuentas', pedido.cuentaId))?.nodo?.enCobro;
  if (enCobro?.dispositivoId !== dispositivoId) {
    await tomarParaCobro(puesto, usuarioId, pedido.cuentaId);
  }
  const huellas = await huellasDe(pedido.partes.flatMap(({ pagos }) => pagos));
  const hecho = await cobrarAqui(puesto, usuarioId, pedido, huellas);
  void puesto.nodo?.cerrarLoCobrado();
  return hecho;
}

const cobrarAqui = (
  puesto: Puesto,
  usuarioId: number,
  { cuentaId, bolsas, partes }: { cuentaId: string; bolsas: number; partes: ParteDelCobro[] },
  huellas: ReadonlyMap<string, string>,
): Promise<CobroHecho> =>
  enTransaccion(puesto.base, async (escritura) => {
    const { parametros } = puesto;
    await exigirPermiso(escritura, usuarioId, 'venta.cobrar');
    const cuenta = await leerCuentaAbierta(escritura, cuentaId);
    const turno = await turnoAbierto(escritura);
    const { empresa, local } = await leerLugar(escritura);
    if (!PUEDE_EMITIR.includes(empresa.estadoSuscripcion)) {
      throw new ErrorDelPos('empresa_no_emite');
    }
    await revisarReloj(escritura, puesto);
    revisarDescuentos(cuenta);

    const ahora = puesto.ahora();
    const emitidoEn = new Date(ahora).toISOString();
    const fecha = fechaEn(new Date(ahora), empresa.zonaHoraria);
    const tasas = await leerTodos(escritura, 'tasa_impuesto');
    const tasa = tasaVigente(fecha, await leerTodos(escritura, 'empresa_regimen'), tasas);
    const montoPorBolsaCent = montoPorBolsa(fecha, tasas);
    if (tasa === null || (bolsas > 0 && montoPorBolsaCent === null)) {
      throw new ErrorDelPos('sin_tasa');
    }
    const condiciones = {
      cuenta,
      ofertas: ofertasDe(
        await leerTodos(escritura, 'promocion'),
        await leerTodos(escritura, 'producto'),
        empresa.zonaHoraria,
      ),
      bolsas,
      montoPorBolsaCent: montoPorBolsaCent ?? 0,
      recargoBp: local.recargoConsumoBp,
      tasa,
      parametros,
    };
    const valorizada = valorizar(condiciones);
    const sinCobro =
      valorizada.totalCent === 0 && cuenta.lineas.every(({ cortesia }) => cortesia !== null);
    if (valorizada.totalCent === 0 && !sinCobro) throw new ErrorDelPos('total_en_cero');
    if (sinCobro ? partes.length > 0 : partes.length < 1 || partes.length > valorizada.totalCent) {
      throw new ErrorDelPos('division_invalida');
    }

    const importes = sinCobro ? [] : partesIguales(valorizada.totalCent, partes.length);
    const cobros = partes.map((parte, i) => {
      const importeCent = importes[i] ?? 0;
      const problema = problemaDelCliente(
        parte.tipo,
        parte.cliente,
        parametros.boletaExigeDocumentoDesdeCent !== null &&
          importeCent >= parametros.boletaExigeDocumentoDesdeCent,
      );
      if (problema) throw new ErrorDelPos(problema);
      return calcularCobro(importeCent, parte.pagos, parte.recibidoCent);
    });

    const vueltoCent = sumar(...cobros.map((cobro) => cobro.vueltoCent));
    const recibidos = partes.flatMap(({ recibidoCent }) => recibidoCent ?? []);
    const pagos = conVuelto(
      partes.flatMap((parte) => parte.pagos),
      recibidos.length === 0 ? null : sumar(...recibidos),
      vueltoCent,
    );

    const pedidos = partes.flatMap((parte) => parte.pagos);
    await gastarTarjetas(escritura, puesto, pedidos, huellas);

    const comprobantes: Comprobante[] = [];
    const contenidos = sinCobro ? [] : comprobantesDe(valorizada, partes.length, condiciones);
    for (const [i, contenido] of contenidos.entries()) {
      const parte = partes[i];
      if (parte === undefined) break;
      const numero = await numerar(escritura, parte.tipo, ahora);
      const comprobante = armarComprobante(cuentaId, parte, contenido, {
        ...numero,
        emitidoEn,
        regimenIgv: tasa.regimen,
        bolsas,
      });
      await escritura.objectStore('comprobantes').add(comprobante);
      comprobantes.push(comprobante);
    }

    const operacionUuid = crypto.randomUUID();
    const cobrada: Cuenta = {
      ...cuenta,
      estado: 'cobrada',
      turnoId: turno.id,
      diaOperativo: turno.diaOperativo,
      cobradaEn: emitidoEn,
      pagos,
      totalCent: valorizada.totalCent,
      operacionUuid,
    };
    await escritura.objectStore('cuentas').put(cobrada);
    if (cuenta.nodo !== null) {
      await guardarAjuste(escritura, 'cierresEnElNodo', [
        ...((await leerAjuste(escritura, 'cierresEnElNodo')) ?? []),
        { operacionUuid: crypto.randomUUID(), cuentaId, usuarioId, cobradaEn: emitidoEn },
      ]);
    }
    const permisos = await subirAutorizaciones(escritura, puesto, cuenta);

    const venta = await encolar(escritura, puesto, {
      tipo: 'venta.registrar',
      usuarioId,
      operacionUuid,
      dependeDe: [...aperturaDe(turno), ...permisos].slice(0, DEPENDENCIAS),
      datos: {
        ventaId: cuentaId,
        diaOperativo: turno.diaOperativo,
        turnoId: turno.id,
        canal: cuenta.canal,
        mesaId: cuenta.mesaId,
        mesasUnidas: cuenta.mesasUnidas,
        numeroPedido: cuenta.numeroPedido,
        clienteId: null,
        mozoId: cuenta.abiertaPor,
        cajeroId: usuarioId,
        abiertaEn: cuenta.abiertaEn,
        cobradaEn: emitidoEn,
        bolsas,
        recargoBp: local.recargoConsumoBp,
        recargoBase: local.recargoConsumoBp === 0 ? null : parametros.recargoSobre,
        lineas: [...lineasDeLaVenta(cuenta, valorizada), ...lineasAnuladas(cuenta, tasa.tasaBp)],
        pagos: cobrada.pagos.map((pago, i) => {
          const tarjeta = pedidos[i]?.tarjeta;
          return tarjeta
            ? { ...pago, tarjetaCodigo: tarjeta.codigo, tarjetaSinRed: tarjeta.sinRed }
            : pago;
        }),
        promociones: valorizada.promociones,
        totales: {
          consumoCent: valorizada.consumoCent,
          descuentoCent: valorizada.descuentoCent,
          recargoCent: valorizada.recargoCent,
          icbperCent: valorizada.icbperCent,
          propinaCent: sumar(...cobros.map(({ propinaCent }) => propinaCent)),
          totalCent: valorizada.totalCent,
        },
      },
    });
    await subirPlatosAnulados(escritura, puesto, cuenta, [venta]);
    for (const { id, cuentaId: ventaId, ...datos } of comprobantes) {
      await encolar(escritura, puesto, {
        tipo: 'comprobante.emitir',
        usuarioId,
        dependeDe: [venta],
        datos: { comprobanteId: id, ventaId, ...datos },
      });
    }
    return {
      cuenta: cobrada,
      comprobantes,
      vueltoCent,
    };
  });

function armarComprobante(
  cuentaId: string,
  { tipo, cliente }: ParteDelCobro,
  { lineas, calculado }: ParteDeComprobante,
  emision: Pick<Comprobante, 'serie' | 'correlativo' | 'emitidoEn' | 'regimenIgv' | 'bolsas'>,
): Comprobante {
  return {
    id: crypto.randomUUID(),
    cuentaId,
    tipo,
    ...emision,
    cliente,
    lineas,
    totalGravadoCent: calculado.totalGravadoCent,
    totalExoneradoCent: calculado.totalExoneradoCent,
    totalInafectoCent: calculado.totalInafectoCent,
    totalIgvCent: calculado.totalIgvCent,
    totalIcbperCent: calculado.totalIcbperCent,
    totalRecargoCent: calculado.totalRecargoCent,
    importeTotalCent: calculado.importeTotalCent,
  };
}
