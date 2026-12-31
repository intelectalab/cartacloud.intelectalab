import { sumar } from '@cartacloud/dominio-ts';
import { ErrorDelPos } from '../datos/error-del-pos';
import type { Autorizacion, Cuenta, Linea } from '../datos/tipos';
import { importeDeLinea } from '../dominio/totales';
import { ajustarLinea, cambiar, lineaDe, UNIDAD } from './cuentas';
import { usarAutorizacion, type Puesto } from './puesto';

const juntarParte = (cuenta: Cuenta, linea: Linea): Linea[] =>
  cuenta.lineas.flatMap((otra) => {
    if (otra.id === linea.id) return [];
    return otra.id === linea.parteDe
      ? [{ ...otra, cantidadMil: otra.cantidadMil + linea.cantidadMil }]
      : [otra];
  });

export const ponerCortesia = async (
  puesto: Puesto,
  usuarioId: number,
  {
    cuentaId,
    lineaId,
    cantidad,
    causa,
    autorizacion,
  }: {
    cuentaId: string;
    lineaId: string;
    cantidad: number;
    causa: string | null;
    autorizacion?: Autorizacion | undefined;
  },
): Promise<Cuenta> => {
  const [hecha] = await cambiar(
    puesto,
    usuarioId,
    cuentaId,
    'pedido.tomar',
    async (cuenta, escritura, usuario) => {
      const linea = lineaDe(cuenta, lineaId);
      const conLineas = (nuevas: Linea[]): Cuenta => ({
        ...cuenta,
        lineas: cuenta.lineas.flatMap((actual) => (actual.id === lineaId ? nuevas : [actual])),
        porCobrarDesde: null,
      });
      if (causa === null) {
        const cobrada: Linea = { ...linea, cortesia: null };
        return {
          cuentas: [
            linea.parteDe === null
              ? conLineas([cobrada])
              : { ...cuenta, lineas: juntarParte(cuenta, linea), porCobrarDesde: null },
          ],
          enElNodo: ajustarLinea(cuenta, {
            ...cobrada,
            parteDe: null,
            id: linea.parteDe ?? linea.id,
          }),
        };
      }
      if (causa.trim() === '') throw new ErrorDelPos('motivo_faltante');
      const invitadaMil = cantidad * UNIDAD;
      if (!Number.isSafeInteger(cantidad) || cantidad < 1 || invitadaMil > linea.cantidadMil) {
        throw new ErrorDelPos('cantidad_invalida');
      }
      if (cuenta.lineas.some(({ parteDe }) => parteDe === linea.id)) {
        throw new ErrorDelPos('quitar_cortesia');
      }
      if (autorizacion) {
        await usarAutorizacion(escritura, puesto, autorizacion, {
          capacidad: 'cortesia.aplicar',
          objetoId: cuentaId,
        });
      }
      const quedaMil = linea.cantidadMil - invitadaMil;
      const parteDe = quedaMil === 0 || cuenta.nodo === null ? linea.parteDe : linea.id;
      const invitada: Linea = {
        ...linea,
        id: quedaMil === 0 ? linea.id : crypto.randomUUID(),
        parteDe,
        cantidadMil: invitadaMil,
        descuento: null,
        cortesia: {
          causa: causa.trim(),
          aplicadaPor: usuarioId,
          autorizacionId: autorizacion?.id ?? null,
        },
        autorizaciones: [...linea.autorizaciones, ...(autorizacion ? [autorizacion] : [])],
      };
      const queda = { ...linea, cantidadMil: quedaMil };
      if (quedaMil > 0 && linea.descuento?.tipo === 'monto') {
        throw new ErrorDelPos('quitar_descuento_de_linea');
      }
      const nueva = conLineas(quedaMil === 0 ? [invitada] : [queda, invitada]);
      const sinAutorizar = sumar(
        ...nueva.lineas
          .filter(({ cortesia }) => cortesia !== null && cortesia.autorizacionId === null)
          .map(importeDeLinea),
      );
      if (autorizacion === undefined && sinAutorizar > usuario.topes.cortesiaCent) {
        throw new ErrorDelPos('cortesia_sobre_tope');
      }
      return {
        cuentas: [nueva],
        enElNodo: ajustarLinea(cuenta, {
          ...invitada,
          descuento: quedaMil > 0 ? linea.descuento : null,
        }),
      };
    },
  );
  return hecha;
};
