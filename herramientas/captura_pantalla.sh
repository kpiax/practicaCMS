#!/usr/bin/env bash
# Captura real de la pantalla completa (para páginas web: Drupal, DockerHub...).
# Si se indica una URL, la abre en el navegador predeterminado y espera a que cargue.
# Guarda la imagen en docs/capturas/<nombre>.png sin modificarla.
#
# Uso:  herramientas/captura_pantalla.sh <nombre> [url] [segundos_de_espera]
# Ej.:  herramientas/captura_pantalla.sh ex1-07-panel-configuracion http://localhost:8080/admin/config/services/cc-sentiment 8

set -uo pipefail

if [[ $# -lt 1 ]]; then
  echo "Uso: $0 <nombre> [url] [segundos_de_espera]" >&2
  exit 2
fi

NOMBRE="$1"
URL="${2:-}"
ESPERA="${3:-6}"

if [[ ! "$NOMBRE" =~ ^ex[0-9]+-[0-9]{2}(-[a-z0-9]+)*(-b)?$ ]]; then
  echo "Nombre no válido: '$NOMBRE'. Formato: exN-NN-descripcion-corta (minúsculas, números y guiones)." >&2
  exit 2
fi

RAIZ="$(git rev-parse --show-toplevel 2>/dev/null || pwd)"
DIR_CAP="$RAIZ/docs/capturas"
mkdir -p "$DIR_CAP"
PNG="$DIR_CAP/$NOMBRE.png"

if [[ -e "$PNG" ]]; then
  echo "Ya existe una captura con el nombre '$NOMBRE'. No se sobrescribe: usa otro nombre (por ejemplo, $NOMBRE-b)." >&2
  exit 3
fi

anotar_pendiente() {
  local motivo="$1"
  local f="$DIR_CAP/PENDIENTES.md"
  [[ -f "$f" ]] || printf '# Capturas pendientes de hacer a mano\n\nEjecuta cada comando en una terminal donde se vea usuario@hostname y guarda la imagen con el nombre indicado en docs/capturas/.\n\n' > "$f"
  printf -- '- [ ] `%s.png` · %s · captura de pantalla de: %s\n' "$NOMBRE" "$motivo" "${URL:-(pantalla actual)}" >> "$f"
}

if [[ -z "${DISPLAY:-}" ]] || ! command -v import >/dev/null 2>&1; then
  echo "AVISO: no hay entorno gráfico o falta ImageMagick. Se apunta en PENDIENTES.md." >&2
  anotar_pendiente "sin entorno gráfico"
  exit 1
fi

if [[ -n "$URL" ]]; then
  xdg-open "$URL" >/dev/null 2>&1 &
  sleep "$ESPERA"
fi

import -window root "$PNG" 2>/dev/null

if [[ ! -s "$PNG" ]]; then
  rm -f "$PNG"
  echo "AVISO: no se ha podido guardar la imagen. Se apunta en PENDIENTES.md." >&2
  anotar_pendiente "no se pudo guardar la imagen"
  exit 1
fi

DESV="$(identify -format '%[fx:standard_deviation]' "$PNG" 2>/dev/null || echo 1)"
if awk -v d="$DESV" 'BEGIN { exit !(d < 0.001) }'; then
  rm -f "$PNG"
  echo "AVISO: la imagen ha salido vacía (¿sesión Wayland?). Se apunta en PENDIENTES.md." >&2
  anotar_pendiente "imagen vacía (posible sesión Wayland)"
  exit 1
fi

echo "Captura guardada: ${PNG#$RAIZ/}"
