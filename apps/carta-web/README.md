# apps/carta-web

Carta pública de cada restaurante, con su marca: carta por local, pedido desde la mesa, para llevar, delivery, reservas, fila, autopedido y pantalla de listos.

- Todo sale de `/v1/publico` y no usa sesión. El código de la dirección dice qué empresa y qué local abre.
- Los códigos QR se crean e imprimen en el panel, en Configuración, Códigos QR.

## Comandos

- `npm run carta:iniciar`: abre http://localhost:5195.
- `npm run ts:carta`: compila en `dist`.

## Variables

| Variable | Dónde | Para qué |
|---|---|---|
| `PANEL_API` | aquí | De dónde se leen los datos al desarrollar |
| `VITE_PANEL_URL` | aquí | Dirección del panel para "Acceso del personal". Solo sale en la carta del local |
| `CARTA_URL` | `apps/api` | Dirección pública que llevan los códigos QR. Cambiarla obliga a imprimirlos otra vez |

El servidor web debe entregar `index.html` para cualquier dirección.
