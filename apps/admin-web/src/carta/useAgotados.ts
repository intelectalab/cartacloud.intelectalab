import { useState } from 'react';
import { useEnvio, usePeticion } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { useFiltros } from '../estructura/filtros';
import { useSesion } from '../estructura/sesion';
import { listarTodo } from '../recursos/useTodo';
import type { Agotado } from './tipos';

export function useAgotados() {
  const { local } = useFiltros();
  const { locales } = useSesion();
  const { enviar, enviando } = useEnvio();
  const avisar = useAvisar();
  const [version, setVersion] = useState(0);
  const pedido = local ?? (locales.length === 1 ? locales[0]?.id : null) ?? null;
  const consulta = usePeticion('agotados', JSON.stringify([pedido, version]), (cliente, senal) =>
    listarTodo<Agotado>(cliente, RUTAS.agotados.ruta, { local_id: pedido }, senal),
  );
  const cambiar = async (ruta: string, cuerpo: unknown, aviso: string) => {
    const hecho = await enviar('crear', ruta, cuerpo, ({ detalle }) => {
      avisar('mal', detalle);
    });
    if (hecho === null) return false;
    avisar('bien', aviso);
    setVersion((antes) => antes + 1);
    return true;
  };
  return {
    consulta,
    enviando,
    locales: pedido === null ? locales : locales.filter(({ id }) => id === pedido),
    marcar: (local_id: number, producto_id: number, nombre: string) =>
      cambiar(RUTAS.agotados.ruta, { local_id, producto_id }, `${nombre} quedó agotado.`),
    retirar: (id: number | string, nombre: string) =>
      cambiar(
        `${RUTAS.agotados.ruta}/${String(id)}/retiro`,
        undefined,
        `${nombre} se puede vender otra vez.`,
      ),
  };
}
