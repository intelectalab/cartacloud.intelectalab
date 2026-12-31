import type { DatosDeSesion } from '../src/acceso/Puerta';
import type { Peticion } from './ejemplos';

export const PERMISOS = [
  ['pedido.tomar', 'venta', 'Tomar pedido'],
  ['venta.cobrar', 'venta', 'Cobrar'],
  ['cuenta.dividir', 'venta', 'Dividir cuenta'],
  ['comprobante.anular', 'sensible', 'Anular comprobante (nota o baja)', true],
  ['cortesia.aplicar', 'sensible', 'Cortesía sobre el tope', true],
  ['turno.abrir', 'caja', 'Abrir turno'],
  ['turno.cerrar', 'caja', 'Cerrar turno'],
  ['catalogo.editar', 'catalogo', 'Editar catálogo', false, 'empresa'],
  ['precio.editar', 'catalogo', 'Editar precios', false, 'ambos'],
  ['agotado.marcar', 'catalogo', 'Marcar agotado'],
  ['receta.ver', 'recetas', 'Ver receta', false, 'ambos'],
  ['receta.ver_costo', 'recetas', 'Ver costo de receta', true, 'ambos'],
  ['receta.editar', 'recetas', 'Editar receta', false, 'empresa'],
  ['inventario.mover', 'inventario', 'Registrar movimientos'],
  ['inventario.contar', 'inventario', 'Conteo físico'],
  ['compra.registrar', 'inventario', 'Registrar compras'],
  ['personal.programar', 'personal', 'Programar turnos', true],
  ['propina.liquidar', 'personal', 'Liquidar propinas'],
  ['reporte.operativo', 'reportes', 'Reportes operativos', false, 'ambos'],
  ['reporte.financiero', 'reportes', 'Reportes financieros', true, 'ambos'],
  ['usuario.gestionar', 'admin', 'Gestionar usuarios', true, 'ambos'],
  ['rol.gestionar', 'admin', 'Gestionar roles', true, 'empresa'],
  ['dispositivo.registrar', 'admin', 'Registrar dispositivos y traspasos', true, 'ambos'],
  ['configuracion.editar', 'admin', 'Editar configuración', true, 'ambos'],
  ['cadena.comparar', 'cadena', 'Comparar locales', false, 'empresa'],
].map(([codigo, grupo, descripcion, sensible = false, alcance = 'local']) => ({
  codigo: String(codigo),
  grupo,
  descripcion,
  sensible,
  alcance,
}));

const TODAS = PERMISOS.map(({ codigo }) => codigo);

export const SESION: DatosDeSesion = {
  id: 1,
  nombre: 'Persona de prueba',
  correo: 'persona@ejemplo.test',
  segundo_factor: false,
  rol: 'Dueño',
  capacidades: TODAS,
  locales: [
    { id: 1, nombre: 'Local de prueba A' },
    { id: 2, nombre: 'Local de prueba B' },
  ],
};

export const CREDENCIALES = { correo: SESION.correo, contrasena: 'clave-de-prueba' };
export const CODIGO = '123456';

const responder = (cuerpo: unknown, estado = 200) =>
  new Response(JSON.stringify(cuerpo), { status: estado });
const hecho = () => new Response(null, { status: 204 });
const problema = (estado: number, codigo: string, title: string, detalle: string) =>
  responder({ title, status: estado, codigo, detalle }, estado);

export function crearAccesoDePrueba(inicial: DatosDeSesion = SESION) {
  let sesion = { ...inicial };
  let siguiente = 100;
  const roles = [
    { id: 1, nombre: 'Dueño', de_fabrica: true, topes: [10000, 100000, 50000], tiene: TODAS },
    {
      id: 2,
      nombre: 'Cajero',
      de_fabrica: true,
      topes: [1000, 2000, 500],
      tiene: ['venta.cobrar', 'cuenta.dividir', 'turno.abrir', 'turno.cerrar'],
    },
    {
      id: 3,
      nombre: 'Encargado de noche',
      de_fabrica: false,
      topes: [1550, 5000, 2000],
      tiene: ['pedido.tomar', 'venta.cobrar', 'turno.abrir', 'turno.cerrar', 'receta.ver'],
    },
  ].map(({ topes: [descuento, cortesia, faltante], tiene, ...rol }) => ({
    ...rol,
    tope_descuento_bp: descuento,
    tope_cortesia_cent: cortesia,
    tope_faltante_cent: faltante,
    activo: true,
    pide_pin: true,
    autoriza_lo_propio: true,
    capacidades: [...tiene],
    sin_tope: tiene.includes('cortesia.aplicar') ? ['tope_cortesia_cent'] : [],
  }));
  const asignar = (rolId: number, localId: number | null) => ({
    id: siguiente++,
    rol_id: rolId,
    rol: roles.find(({ id }) => id === rolId)?.nombre ?? '',
    local_id: localId,
    local: sesion.locales.find(({ id }) => id === localId)?.nombre ?? null,
  });
  const personas = [
    { nombre: 'Persona de prueba', puesto: 'Administración', rol: [1, null] as const },
    { nombre: 'Rosa de prueba', puesto: 'Caja', rol: [2, 1] as const },
    { nombre: 'Tomás de prueba', puesto: null, rol: null },
    { nombre: 'Úrsula de prueba', puesto: 'Salón', rol: null, activo: false },
  ].map(({ nombre, puesto, rol, activo = true }, i) => ({
    id: i + 1,
    nombre,
    puesto,
    usuario_pos: `prueba${String(i + 1)}`,
    documento: null,
    telefono: i === 1 ? '999 000 111' : null,
    activo,
    tiene_pin: false,
    pide_pin: null as boolean | null,
    autoriza_lo_propio: null as boolean | null,
    asignaciones: rol === null ? [] : [asignar(rol[0], rol[1])],
    correo: i === 0 ? sesion.correo : null,
  }));

  const enlistar = (filas: readonly { nombre: string }[], q = '') =>
    responder({
      datos: filas.filter(({ nombre }) => nombre.toLowerCase().includes(q.toLowerCase())),
      siguiente_cursor: null,
    });

  function deSesion(ruta: string, datos: Record<string, unknown>): Response | undefined {
    switch (ruta) {
      case '/v1/sesion':
        if (
          datos['correo'] !== CREDENCIALES.correo ||
          datos['contrasena'] !== CREDENCIALES.contrasena
        ) {
          return problema(
            401,
            'credenciales_invalidas',
            'No pudimos ingresar',
            'El correo, la contraseña o el código no coinciden. Revísalos e inténtalo de nuevo.',
          );
        }
        if (sesion.segundo_factor && datos['codigo'] !== CODIGO) {
          return problema(401, 'falta_segundo_factor', 'Falta tu código', 'Escribe el código.');
        }
        return responder({ token: 'token-de-prueba', vence_en: '2027-01-01T05:00:00Z' }, 201);
      case '/v1/sesion/cierre':
        return hecho();
      case '/v1/sesion/segundo-factor':
        return responder({
          secreto: 'SECRETODEPRUEBA234567',
          direccion: 'otpauth://totp/Prueba:persona?secret=SECRETODEPRUEBA234567&issuer=Prueba',
        });
      case '/v1/sesion/segundo-factor/confirmacion':
        if (datos['codigo'] !== CODIGO) {
          return problema(422, 'codigo_invalido', 'Código incorrecto', 'El código no coincide.');
        }
        sesion = { ...sesion, segundo_factor: true };
        return hecho();
      case '/v1/sesion/segundo-factor/baja':
        if (datos['contrasena'] !== CREDENCIALES.contrasena) {
          return problema(422, 'codigo_invalido', 'Código incorrecto', 'El código no coincide.');
        }
        sesion = { ...sesion, segundo_factor: false };
        return hecho();
      case '/v1/acceso/contrasena':
        return datos['enlace'] === 'vencido'
          ? problema(422, 'enlace_vencido', 'Enlace vencido', 'Este enlace ya se usó o venció.')
          : hecho();
      default:
        return undefined;
    }
  }

  function cambiar(ruta: string, datos: Record<string, unknown>): Response | undefined {
    const [, , base, id, accion, sub] = ruta.split('/');
    if (base === 'asignaciones') {
      for (const persona of personas) {
        persona.asignaciones = persona.asignaciones.filter((una) => String(una.id) !== id);
      }
      return hecho();
    }
    if (base === 'usuarios') {
      if (id === undefined) {
        const nueva = {
          id: siguiente++,
          puesto: null,
          documento: null,
          telefono: null,
          activo: true,
          tiene_pin: false,
          pide_pin: null,
          autoriza_lo_propio: null,
          asignaciones: [],
          correo: null,
          ...(datos as { nombre: string; usuario_pos: string }),
        };
        personas.push(nueva);
        return responder(nueva, 201);
      }
      const persona = personas.find((una) => String(una.id) === id);
      if (persona === undefined) return undefined;
      if (accion === undefined) Object.assign(persona, datos);
      if (accion === 'baja') Object.assign(persona, { activo: false, asignaciones: [] });
      if (accion === 'alta') persona.activo = true;
      if (accion === 'pin') persona.tiene_pin = true;
      if (accion === 'acceso') {
        persona.correo = String(datos['correo']);
        return responder({ enlace: 'enlace-de-prueba', por_correo: true }, 201);
      }
      if (accion === 'asignaciones') {
        const nueva = asignar(Number(datos['rol_id']), datos['local_id'] as number | null);
        persona.asignaciones = [...persona.asignaciones, nueva];
        return responder(nueva, 201);
      }
      return accion === undefined ? responder(persona) : hecho();
    }
    if (base !== 'roles') return undefined;
    if (id === undefined) {
      const origen = roles.find((uno) => uno.id === datos['copiar_de']);
      if (origen === undefined) return undefined;
      const nuevo = {
        ...origen,
        id: siguiente++,
        nombre: String(datos['nombre']),
        de_fabrica: false,
        capacidades: [...origen.capacidades],
      };
      roles.push(nuevo);
      return responder(nuevo, 201);
    }
    const rol = roles.find((uno) => String(uno.id) === id);
    if (rol === undefined) return undefined;
    if (accion === undefined) {
      Object.assign(rol, datos);
      return responder(rol);
    }
    if (accion === 'baja') {
      if (personas.some(({ asignaciones }) => asignaciones.some((una) => una.rol_id === rol.id))) {
        return problema(409, 'rol_en_uso', 'Rol en uso', 'Hay personas con este rol.');
      }
      rol.activo = false;
    }
    if (accion === 'permisos') {
      const permiso = String(datos['permiso']);
      rol.capacidades =
        sub === 'retiro'
          ? rol.capacidades.filter((uno) => uno !== permiso)
          : [...rol.capacidades, permiso];
    }
    return hecho();
  }

  return ({ metodo, ruta, parametros, cuerpo }: Peticion): Response | undefined => {
    const datos = (cuerpo ?? {}) as Record<string, unknown>;
    if (metodo !== 'GET') return deSesion(ruta, datos) ?? cambiar(ruta, datos);
    if (ruta === '/v1/sesion') return responder(sesion);
    if (ruta === '/v1/capacidades') return responder({ datos: PERMISOS });
    if (ruta === '/v1/usuarios') return enlistar(personas, parametros['q']);
    if (ruta === '/v1/roles') return enlistar(roles, parametros['q']);
    const [, base, id] = /^\/v1\/(usuarios|roles)\/(\d+)$/.exec(ruta) ?? [];
    const fila = (base === 'usuarios' ? personas : roles).find((una) => String(una.id) === id);
    return fila === undefined ? undefined : responder(fila);
  };
}
