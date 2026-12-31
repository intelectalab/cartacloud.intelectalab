import { ErrorDelPos } from '../datos/error-del-pos';
import type { Autorizacion, CausaDeAnulacion, Cuenta } from '../datos/tipos';
import { enElNodo } from '../nodo/traductor';
import { cambiar, lineaDe, UNIDAD } from './cuentas';
import { usarAutorizacion, type Puesto } from './puesto';

function exigirCompartida({ nodo }: Cuenta): void {
  if (nodo === null) throw new ErrorDelPos('pedido_sin_nodo');
}

export const enviarACocina = async (
  puesto: Puesto,
  usuarioId: number,
  { cuentaId, lineaIds }: { cuentaId: string; lineaIds: readonly string[] },
): Promise<Cuenta> => {
  const [enviada] = await cambiar(puesto, usuarioId, cuentaId, 'comanda.enviar', (cuenta) => {
    exigirCompartida(cuenta);
    const elegidas = cuenta.lineas.filter(
      ({ id, tanda }) => tanda === null && lineaIds.includes(id),
    );
    if (elegidas.length === 0) throw new ErrorDelPos('nada_por_enviar');
    return {
      cuentas: [cuenta],
      enElNodo: {
        tipo: 'enviar_tanda',
        datos: { linea_ids: [...new Set(elegidas.map(enElNodo))] },
      },
    };
  });
  return enviada;
};

export const anularEnviado = async (
  puesto: Puesto,
  usuarioId: number,
  {
    cuentaId,
    lineaId,
    cantidad,
    causa,
    causaTexto,
    yaPreparado,
    autorizacion,
  }: {
    cuentaId: string;
    lineaId: string;
    cantidad: number;
    causa: CausaDeAnulacion;
    causaTexto: string;
    yaPreparado: boolean;
    autorizacion: Autorizacion;
  },
): Promise<Cuenta> => {
  if (causa === 'otro' && causaTexto.trim() === '') throw new ErrorDelPos('motivo_faltante');
  const cantidadMil = cantidad * UNIDAD;
  const [actual] = await cambiar(
    puesto,
    usuarioId,
    cuentaId,
    'pedido.tomar',
    async (cuenta, escritura) => {
      exigirCompartida(cuenta);
      const linea = lineaDe(cuenta, lineaId);
      if (linea.parteDe !== null) throw new ErrorDelPos('quitar_cortesia');
      if (!Number.isSafeInteger(cantidad) || cantidad < 1 || cantidadMil > linea.cantidadMil) {
        throw new ErrorDelPos('cantidad_invalida');
      }
      await usarAutorizacion(escritura, puesto, autorizacion, {
        capacidad: 'item.anular_enviado',
        objetoId: lineaId,
      });
      return {
        cuentas: [cuenta],
        enElNodo: {
          tipo: 'anular_linea',
          datos: {
            linea_id: lineaId,
            cantidad_mil: cantidadMil,
            causa,
            causa_texto: causaTexto.trim() === '' ? null : causaTexto.trim(),
            ya_preparado: yaPreparado,
            anulacion_id: crypto.randomUUID(),
            autorizacion_id: autorizacion.id,
            autorizacion,
          },
        },
      };
    },
  );
  return actual;
};

export const tomarParaCobro = async (
  puesto: Puesto,
  usuarioId: number,
  cuentaId: string,
  forzar = false,
): Promise<void> => {
  const cuenta = await puesto.base.get('cuentas', cuentaId);
  if (cuenta?.nodo == null || !puesto.nodo?.conectado) return;
  await puesto.nodo.operar(usuarioId, cuentaId, {
    tipo: 'tomar_para_cobro',
    datos: { version: cuenta.nodo.version, forzar },
  });
};

export const soltarCobro = async (
  puesto: Puesto,
  usuarioId: number,
  cuentaId: string,
): Promise<void> => {
  const cuenta = await puesto.base.get('cuentas', cuentaId);
  if (cuenta?.estado !== 'abierta' || cuenta.nodo?.enCobro == null || !puesto.nodo?.conectado) {
    return;
  }
  await puesto.nodo.operar(usuarioId, cuentaId, { tipo: 'soltar_cobro', datos: {} });
};
