import type { Cliente } from '@panel/api/cliente';
import { crearCliente } from '@panel/api/cliente';
import type { AlmacenDeToken } from '@panel/acceso/token';

const COMUN = '/v1/';
const DEL_EQUIPO = '/v1/backoffice/';

export const comoEquipo = (direccion: string): string =>
  direccion.startsWith(COMUN) ? `${DEL_EQUIPO}${direccion.slice(COMUN.length)}` : direccion;

export const crearClienteDelEquipo = (almacen: AlmacenDeToken): Cliente =>
  crearCliente({
    base: '',
    obtenerToken: almacen.leer,
    alPerderSesion: almacen.olvidar,
    buscar: (direccion, opciones) => fetch(comoEquipo(direccion), opciones),
  });
