# apps/admin-web

Panel de administración del restaurante. Trabaja en línea contra la API.

No van aquí precios, permisos ni reglas de negocio: los resuelve el servidor.

## Iniciar

- Se entra por `/ingresar`. Sin sesión, cualquier otra dirección lleva al sitio de venta (`VITE_SITIO_URL`) o, si se llegó con `?desde=` y el código de un restaurante, a su página (`VITE_CARTA_URL`).
- `npm run panel:iniciar` abre el panel en `http://localhost:5190`. Envía `/v1` a la dirección de `PANEL_API` o, si no existe, a `http://127.0.0.1:8000`.
- `http://localhost:5190/tests/muestra/index.html` muestra las pantallas con datos de prueba. No entra en la compilación.
- Los textos de la pantalla no llevan códigos internos ni palabras de desarrollo: `tests/textos.test.ts` lo revisa.
- `npm run ts:panel` compila el panel.

## Activar una ruta de la API

`src/api/rutas.ts` reúne todas las rutas. Una ruta que no está en `RUTAS_LISTAS` nunca se consulta: su pantalla muestra un estado vacío y guardar queda desactivado con el motivo. Cuando el servidor la tenga, agrega su nombre a `RUTAS_LISTAS`.

## Marca

Colores, letra y logo salen de `src/marca`. Ningún componente los fija.
