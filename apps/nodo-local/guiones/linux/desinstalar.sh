#!/usr/bin/env bash
set -euo pipefail

[ "$(id -u)" -eq 0 ] || { echo 'Vuelve a intentarlo con sudo.' >&2; exit 1; }
systemctl disable --now cartacloud-nodo 2>/dev/null || true
rm -f /etc/systemd/system/cartacloud-nodo.service
systemctl daemon-reload
echo 'Listo. El programa ya no se enciende solo. Su información sigue en /var/lib/cartacloud-nodo.'
echo 'Retíralo también en el panel, en Configuración, Programa del local.'
