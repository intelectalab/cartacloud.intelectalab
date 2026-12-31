# apps/nodo-local

Programa que queda encendido en una computadora del local. Imprime comandas, precuentas y comprobantes, y une a los mozos con la caja aunque se caiga internet.

No emite comprobantes, no numera y no cobra.

## Probarlo en desarrollo

Necesita Node 24. No tiene dependencias.

1. En el panel, Configuración, Programa del local, crea el código.
2. Regístralo: `node apps/nodo-local/src/principal.ts registrar <código> --nube http://127.0.0.1:8000`
3. Enciéndelo: `node apps/nodo-local/src/principal.ts iniciar`
4. Mira su estado: `node apps/nodo-local/src/principal.ts estado`

Usa el puerto 9180 y guarda su información en la carpeta `.cartacloud-nodo` del usuario. Se cambian con `--puerto` y `--datos`.

Pruebas: `npx vitest run --project nodo`

## Instalarlo como servicio

| Sistema | Revisar sin cambiar nada | Instalar |
|---|---|---|
| Windows, en Windows PowerShell como administrador | `guiones\windows\instalar.ps1 -SoloRevisar` | `guiones\windows\instalar.ps1 -Codigo <código>` |
| Linux con systemd | `guiones/linux/instalar.sh --solo-revisar` | `sudo guiones/linux/instalar.sh --codigo <código>` |

El servicio corre con una cuenta sin privilegios, se enciende con la computadora y revive si se cae. En Windows abre el puerto solo en redes privadas; en Linux el cortafuegos se configura a mano. Desinstalar conserva la información.

Para actualizar, vuelve a ejecutar el instalador sin código. Todavía no se actualiza solo.

## Impresoras

- **Por red**: ESC/POS por el puerto 9100, en 58 y 80 mm.
- **Conectadas a la computadora**: con el nombre que tienen en el sistema. Aquí "impreso" significa que el sistema aceptó el trabajo.
- Si la conexión se corta a mitad de una impresión, el trabajo queda como incierto y pide mirar el papel. No se repite solo.
