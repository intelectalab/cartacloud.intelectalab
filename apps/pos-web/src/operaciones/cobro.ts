import { sumar } from '@cartacloud/dominio-ts';
import { enTransaccion, leerAjuste, type Escritura } from '../datos/base';
import { ErrorDelPos } from '../datos/error-del-pos';
import type {
  ClienteDelComprobante,
  Comprobante,
  Cuenta,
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
import { problemaDelCliente } from '../dominio/documentos';
import { fechaEn } from '../dominio/fechas';
import { montoPorBolsa, tasaVigente } from '../dominio/impuestos';
import { estadoDelReloj } from '../dominio/reloj';
import { leerCuentaAbierta, revisarDescuentos } from './cuentas';
import {
  aperturaDe,
  encolar,
  exigirPermiso,
  leerLugar,
  leerTodos,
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

const PUEDE_EMITIR = ['prueba', 'activa', 'en_gracia'];

async function revisarReloj(escritura: Escritura, puesto: Puesto): Promise<void> {
  const reloj = (await leerAjuste(escritura, 'reloj')) ?? { desfaseMs: 0, horaVista: 0 };
  if (estadoDelReloj(reloj, puesto.ahora(), puesto.parametros) === 'bloquea') {
    throw new ErrorDelPos('reloj_desfasado');
  }
}

async function numerar(
  escritura: Escritura,
  tipo: TipoDeComprobante,
  ahora: number,
): Promise<{ serie: string; correlativo: number }> {
  const almacen = escritura.objectStore('series');
  const serie = (await almacen.getAll()).find(
    (candidata) => candidata.tipo === tipo && candidata.estado === 'activa',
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
  return pagos.map((pago, i) => ({
    ...pago,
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
      modificadores: linea.modificadores.map((elegido) => ({
        id: crypto.randomUUID(),
        ...elegido,
      })),
      autorizacionId: linea.descuento?.autorizacionId ?? cuenta.descuento?.autorizacionId ?? null,
      agregadoPor: linea.agregadoPor,
      agregadoEn: linea.agregadoEn,
      enviadoCocinaEn: linea.enviadoCocinaEn,
    };
  });

export const cobrar = (
  puesto: Puesto,
  usuarioId: number,
  { cuentaId, bolsas, partes }: { cuentaId: string; bolsas: number; partes: ParteDelCobro[] },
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
      bolsas,
      montoPorBolsaCent: montoPorBolsaCent ?? 0,
      recargoBp: local.recargoConsumoBp,
      tasa,
      parametros,
    };
    const valorizada = valorizar(condiciones);
    if (valorizada.totalCent === 0) throw new ErrorDelPos('total_en_cero');
    if (partes.length === 0 || partes.length > valorizada.totalCent) {
      throw new ErrorDelPos('division_invalida');
    }

    const importes = partesIguales(valorizada.totalCent, partes.length);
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

    const comprobantes: Comprobante[] = [];
    for (const [i, contenido] of comprobantesDe(valorizada, partes.length, condiciones).entries()) {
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

    const cobrada: Cuenta = {
      ...cuenta,
      estado: 'cobrada',
      turnoId: turno.id,
      diaOperativo: turno.diaOperativo,
      cobradaEn: emitidoEn,
      pagos,
      totalCent: valorizada.totalCent,
    };
    await escritura.objectStore('cuentas').put(cobrada);

    const venta = await encolar(escritura, puesto, {
      tipo: 'venta.registrar',
      usuarioId,
      dependeDe: aperturaDe(turno),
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
        lineas: lineasDeLaVenta(cuenta, valorizada),
        pagos: cobrada.pagos,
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
