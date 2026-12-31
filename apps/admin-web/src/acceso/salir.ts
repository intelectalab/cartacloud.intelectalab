import { useState } from 'react';
import { useNavigate } from 'react-router';
import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAlmacenDeToken } from './contexto';

export function useSalir() {
  const almacen = useAlmacenDeToken();
  const navegar = useNavigate();
  const { enviar } = useEnvio();
  const [saliendo, setSaliendo] = useState(false);
  const salir = async () => {
    setSaliendo(true);
    await enviar('crear', `${RUTAS.sesion.ruta}/cierre`, undefined);
    almacen.olvidar();
    await navegar('/ingresar', { replace: true });
  };
  return { salir, saliendo };
}
