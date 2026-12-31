#!/usr/bin/env bash
set -euo pipefail

codigo=''
nube='https://api.cartacloud.com'
revisar=no
while [ $# -gt 0 ]; do
  case "$1" in
    --codigo) codigo="${2:?Escribe el código}"; shift 2 ;;
    --nube) nube="${2:?Escribe la dirección}"; shift 2 ;;
    --solo-revisar) revisar=si; shift ;;
    *) echo "No se reconoce $1" >&2; exit 1 ;;
  esac
done

servicio=cartacloud-nodo
destino=/opt/cartacloud-nodo
datos=/var/lib/cartacloud-nodo
aqui="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
origen="$(cd "$aqui/../.." && pwd)"

node="$(command -v node || true)"
[ -n "$node" ] || { echo 'No se encontró Node. Instala Node 24 y vuelve a intentarlo.' >&2; exit 1; }
version="$("$node" --version)"
mayor="${version#v}"
[ "${mayor%%.*}" -ge 24 ] || { echo "Se necesita Node 24 o más nuevo. Tienes $version." >&2; exit 1; }

if [ "$revisar" = si ]; then
  echo "Todo listo para instalar. El programa iría en $destino y su información en $datos. No se cambió nada."
  exit 0
fi

[ "$(id -u)" -eq 0 ] || { echo 'Vuelve a intentarlo con sudo.' >&2; exit 1; }
systemctl stop "$servicio" 2>/dev/null || true
getent group lp >/dev/null || groupadd --system lp
id -u "$servicio" >/dev/null 2>&1 || useradd --system --user-group --no-create-home --shell /usr/sbin/nologin "$servicio"

install -d -m 0755 "$destino"
install -d -m 0700 -o "$servicio" -g "$servicio" "$datos"
cp -R "$origen/src" "$origen/guiones" "$origen/package.json" "$destino/"
install -m 0755 "$(readlink -f "$node")" "$destino/node"
chown -R root:root "$destino"
chmod -R u=rwX,go=rX "$destino"

if [ -n "$codigo" ]; then
  runuser -u "$servicio" -- "$destino/node" "$destino/src/principal.ts" registrar "$codigo" --nube "$nube" --datos "$datos"
fi

install -m 0644 "$aqui/cartacloud-nodo.service" "/etc/systemd/system/$servicio.service"
systemctl daemon-reload
systemctl enable --now "$servicio"
echo 'Listo. El programa del local está encendido y se abrirá solo al prender la computadora.'
echo 'Si la computadora usa un cortafuegos, permite el puerto 9180 solo desde la red del local.'
