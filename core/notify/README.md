# core/notify

Correo y WhatsApp.

No decide cuándo se avisa: solo entrega el mensaje. Hoy entrega correo con Elastic Email, por API o SMTP. WhatsApp espera al proveedor.

## Enviar un correo

```php
Correo::encolar(
    "comprobante:$id",
    'comprobante',
    new Mensaje($destino, 'Tu comprobante', ['Gracias por tu visita.'], 'Ver comprobante', $direccion),
    venceEnHoras: 24,
);
```

- Se puede llamar dentro de una transacción: si se deshace, el correo no sale.
- Devuelve `false` si el correo está apagado o si esa clave ya se usó. Nunca detiene la operación.
- La clave identifica el aviso. Usarla otra vez no lo repite. No pongas datos personales en ella.
- El tipo solo sirve para la lista de envíos. Cada tipo nuevo necesita su nombre en `apps/backoffice/src/correo/conexion.ts`.
- Los párrafos son texto simple. No hay adjuntos: se envía un enlace.
- `Correo::activo()` dice si hay una conexión guardada.

## Cómo sale

- `correo:enviar` corre cada minuto y necesita encendido el programador de tareas.
- Hasta 6 intentos, con esperas de 1, 5, 15, 60 y 180 minutos.
- Por API, una llave evita el envío doble. Por SMTP, si no hubo respuesta clara no se repite y queda `incierto`.
- El contenido se guarda cifrado mientras espera y se borra al terminar. Queda el tipo, el destino a medias y el resultado.
- `enviado` significa que Elastic Email lo aceptó, no que la persona lo leyó.

En las pruebas usa respuestas falsas. Nunca envíes correos reales.
