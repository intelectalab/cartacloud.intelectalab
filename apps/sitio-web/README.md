# apps/sitio-web

Sitio de venta de CartaCloud: páginas, blog y formulario de demo.

- Los textos, el menú, los planes y el blog salen de `GET /v1/sitio` y se editan en el panel interno (`apps/backoffice`). Aquí solo vive el diseño.
- El formulario guarda en `POST /v1/prospectos`.
- El contenido inicial está en `apps/api/database/sitio/contenido-inicial.json` y se carga una vez con `php artisan sitio:cargar`.

## Comandos

- `npm run sitio:iniciar`: abre http://localhost:5193.
- `npm run ts:sitio`: compila cada página a HTML en `dist/publico`, oculta para los buscadores.

## Variables

| Variable | Para qué |
|---|---|
| `VITE_PANEL_URL` | Dirección del panel. El botón Ingresar abre su `/ingresar` |
| `VITE_PANEL_INTERNO_URL` | Único panel que puede usar la vista previa |
| `SITIO_API` | De dónde se lee el contenido al compilar. Sin ella se usa el inicial |
| `SITIO_URL` | Dirección pública |
| `SITIO_PUBLICO=1` | Compila para publicar. Se detiene si falta confirmar precios, promociones, contacto o textos legales |

Las páginas nuevas necesitan que el servidor web entregue `404.html` como respaldo hasta la siguiente compilación.
