# apps/pos-web

Punto de venta de caja y mostrador. Abre, vende, cobra y cierra el turno sin internet.

| Carpeta | Qué contiene |
|---|---|
| `src/datos` | Base local (IndexedDB): carta, turnos, cuentas, ventas, comprobantes, series y cola de salida |
| `src/dominio` | Reglas sin pantalla ni base: totales, opciones, cobro, reloj, documentos |
| `src/operaciones` | Lo que hace una persona. Cada operación guarda el cambio y su cola en una sola transacción |
| `src/sincronizacion` | Registro del equipo y sincronización. Solo `traductor.ts` conoce los nombres del servidor |
| `src/estado` | Une la base local con las pantallas |
| `src/pantallas`, `src/componentes`, `src/estilos` | Lo que se ve |
| `src/trabajador.ts` | Guarda la aplicación en el equipo para abrirla sin red |
| `src/parametros.ts` | Lo que aún no está decidido, con su valor provisional |

El cálculo del impuesto vive en `packages/dominio-ts`.

## Comandos

| Comando | Para qué |
|---|---|
| `npm run pos:iniciar` | Abrir en desarrollo, en http://localhost:5191. Necesita la API en el puerto 8000 |
| http://localhost:5191/tests/muestra/index.html | Ver las pantallas con datos de prueba |
| `npm run ts:pos` | Compilar |
| `npx vitest run --project pos` | Correr sus pruebas |

Para probar sin red hay que compilar y abrir la versión compilada (`npm run ver --workspace apps/pos-web`), en Chrome o Edge: en desarrollo la aplicación no se guarda en el equipo.
