# apps/backoffice

Panel interno del equipo de CartaCloud. No se enlaza ni se publica desde el sitio comercial, y su acceso es distinto al de los restaurantes.

- **Restaurantes:** alta, plan, suscripción, enlace del administrador y descarga de sus datos.
- **Alertas y Números del mes:** locales que dejaron de facturar y cómo va CartaCloud.
- **Inteligencia artificial:** clave de OpenAI, tope por plan y gasto por restaurante.
- **Feriados y Equipo:** calendario de las alertas y pronósticos, y quién entra al panel.
- **Interesados:** quienes pidieron una demo, con su etapa, notas y próximo contacto.
- **Sitio web:** páginas, blog, menú, contacto y planes, con vista previa, borrador y publicación.

Reutiliza las piezas de `apps/admin-web` (`@panel/*`) y la vista previa de `apps/sitio-web` (`@sitio/*`). Los campos de cada sección se definen una sola vez en `packages/contenido-sitio`.

## Comandos

- `npm run interno:iniciar`: abre http://localhost:5194.
- `php apps/api/artisan equipo:invitar "Nombre" correo@ejemplo.com`: da acceso a una persona y muestra su enlace.

- `php apps/api/artisan locales:vigilar`: busca locales sin facturar.
- `php apps/api/artisan pronostico:calcular`: guarda pronósticos, avisos y resúmenes. Ambos corren solos cada mañana si el programador de tareas está encendido.

`VITE_SITIO_URL` indica dónde está el sitio.
