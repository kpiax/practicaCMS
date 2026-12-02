#!/usr/bin/env bash
# Instala lo que necesitan los scripts de captura y comprueba el entorno.
# Se ejecuta una vez en cada máquina de ISARD:  sudo herramientas/preparar_maquina.sh

set -euo pipefail

if [[ "$(id -u)" -ne 0 ]]; then
  echo "Ejecútalo con sudo: sudo $0" >&2
  exit 1
fi

apt-get update -qq
apt-get install -y -qq xterm imagemagick xdotool fonts-dejavu-core git curl jq tree xdg-utils

USUARIO="${SUDO_USER:-$USER}"

echo
echo "== Comprobaciones =="

if command -v docker >/dev/null 2>&1; then
  echo "[ok] docker $(docker --version | awk '{print $3}' | tr -d ,)"
  if docker compose version >/dev/null 2>&1; then
    echo "[ok] docker compose"
  else
    echo "[!!] Falta el plugin 'docker compose'."
  fi
  if id -nG "$USUARIO" | grep -qw docker; then
    echo "[ok] $USUARIO está en el grupo docker"
  else
    usermod -aG docker "$USUARIO"
    echo "[--] Se ha añadido $USUARIO al grupo docker. Cierra la sesión y vuelve a entrar."
  fi
else
  echo "[!!] Docker no está instalado."
fi

if command -v node >/dev/null 2>&1; then
  echo "[ok] node $(node --version)"
else
  echo "[--] Node.js no está instalado (hace falta si instalas Claude Code con npm)."
fi

SESION="$(loginctl show-session "$(loginctl | awk -v u="$USUARIO" '$3==u {print $1; exit}')" -p Type --value 2>/dev/null || echo desconocida)"
echo "[--] Tipo de sesión gráfica de $USUARIO: ${SESION:-desconocida}"
if [[ "$SESION" == "wayland" ]]; then
  echo "[!!] Con Wayland las capturas pueden salir en negro. Al iniciar sesión, elige 'Ubuntu on Xorg' (rueda dentada de la pantalla de login)."
fi

echo
echo "Listo. Abre Claude Code desde una terminal del ESCRITORIO de ISARD (no por SSH), para que las capturas funcionen."
