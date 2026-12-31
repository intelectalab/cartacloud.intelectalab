import { crearNodo } from '../../src/nodo.ts';
import type { Quien } from '../../src/tipos.ts';

const [carpeta = '', ventaId = '', lineaId = '', modo = ''] = process.argv.slice(2);
const { almacen, cuentas } = crearNodo({ carpeta });
const { dispositivos, usuarios } = almacen.configuracion();
const [dispositivo] = dispositivos;
const [usuario] = usuarios;
if (!dispositivo || !usuario) throw new Error('Falta la configuración');
const quien: Quien = { dispositivo, usuario };
const operacion = {
  operacion_uuid: '7b1f6c1e-6f0f-4d0a-9d8e-0f6d7a3b2c11',
  tipo: 'quitar_linea',
  venta_id: ventaId,
  ocurrido_en: '2026-12-31T20:20:00-05:00',
  datos: { linea_id: lineaId },
};
if (modo === 'antes') {
  almacen.enTransaccion(() => {
    cuentas.aplicar(operacion, quien);
    process.kill(process.pid, 'SIGKILL');
  });
} else {
  cuentas.aplicar(operacion, quien);
  process.kill(process.pid, 'SIGKILL');
}
setInterval(() => undefined, 1000);
