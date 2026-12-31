# apps/backoffice

Panel interno del equipo de CartaCloud. No se enlaza ni se publica desde el sitio comercial, y su acceso es distinto al de los restaurantes.

- **Interesados:** quienes pidieron una demo, con su etapa, notas y próximo contacto.
- **Sitio web:** páginas, blog, menú, contacto y planes, con vista previa, borrador y publicación.

Reutiliza las piezas de `apps/admin-web` (`@panel/*`) y la vista previa de `apps/sitio-web` (`@sitio/*`). Los campos de cada sección se definen una sola vez en `packages/contenido-sitio`.

## Comandos

- `npm run interno:iniciar`: abre http://localhost:5194.
- `php apps/api/artisan equipo:invitar "Nombre" correo@ejemplo.com`: da acceso a una persona y muestra su enlace.

`VITE_SITIO_URL` indica dónde está el sitio.
