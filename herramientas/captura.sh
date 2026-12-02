#!/usr/bin/env bash
# Captura real de un comando de terminal.
# Abre una ventana de xterm, muestra el prompt usuario@hostname, ejecuta el comando
# y guarda una imagen de esa ventana (docs/capturas/<nombre>.png) y la salida en
# texto (docs/evidencias/<nombre>.log). Devuelve el código de salida del comando.
#
# Uso:   herramientas/captura.sh <nombre> '<comando>'
# Ej.:   herramientas/captura.sh ex1-01-contenedores-desarrollo 'docker compose ps'
#
# Variables opcionales:
#   CAPTURA_TIMEOUT  segundos máximos de espera al comando (por defecto 300)
#   CAPTURA_GEOMETRIA  tamaño de la terminal en columnas x filas (por defecto 140x42)
#   CAPTURA_FUENTE  tamaño de la letra (por defecto 11; con 9 caben unas 135 columnas en una pantalla de 960 px)

set -uo pipefail

if [[ $# -lt 2 ]]; then
  echo "Uso: $0 <nombre> '<comando>'" >&2
  exit 2
fi

NOMBRE="$1"; shift
CMD="$*"
TIMEOUT="${CAPTURA_TIMEOUT:-300}"
GEOMETRIA="${CAPTURA_GEOMETRIA:-140x42}"
FUENTE="${CAPTURA_FUENTE:-11}"

if [[ ! "$NOMBRE" =~ ^ex[0-9]+-[0-9]{2}(-[a-z0-9]+)*(-b)?$ ]]; then
  echo "Nombre no válido: '$NOMBRE'. Formato: exN-NN-descripcion-corta (minúsculas, números y guiones)." >&2
  exit 2
fi

RAIZ="$(git rev-parse --show-toplevel 2>/dev/null || pwd)"
DIR_CAP="$RAIZ/docs/capturas"
DIR_EVI="$RAIZ/docs/evidencias"
mkdir -p "$DIR_CAP" "$DIR_EVI"
PNG="$DIR_CAP/$NOMBRE.png"
LOG="$DIR_EVI/$NOMBRE.log"

if [[ -e "$PNG" || -e "$LOG" ]]; then
  echo "Ya existe una captura con el nombre '$NOMBRE'. No se sobrescribe: usa otro nombre (por ejemplo, $NOMBRE-b)." >&2
  exit 3
fi

DIR_CORTO="${PWD/#$HOME/\~}"
PROMPT="$(whoami)@$(hostname):${DIR_CORTO}\$"
FECHA="$(date '+%Y-%m-%d %H:%M:%S')"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

escribir_log() {
  {
    echo "# Captura: $NOMBRE"
    echo "# Fecha:   $FECHA"
    echo "$PROMPT $CMD"
    cat "$TMP/salida" 2>/dev/null
  } > "$LOG"
}

anotar_pendiente() {
  local motivo="$1"
  local f="$DIR_CAP/PENDIENTES.md"
  [[ -f "$f" ]] || printf '# Capturas pendientes de hacer a mano\n\nEjecuta cada comando en una terminal donde se vea usuario@hostname y guarda la imagen con el nombre indicado en docs/capturas/.\n\n' > "$f"
  printf -- '- [ ] `%s.png` · %s · en `%s` ejecutar: `%s`\n' "$NOMBRE" "$motivo" "$DIR_CORTO" "$CMD" >> "$f"
}

hay_entorno_grafico() {
  [[ -n "${DISPLAY:-}" ]] || return 1
  local h
  for h in xterm import xdotool identify; do
    command -v "$h" >/dev/null 2>&1 || return 1
  done
  return 0
}

# --- Sin entorno gráfico: se ejecuta el comando, se guarda el log y se apunta como pendiente.
if ! hay_entorno_grafico; then
  echo "AVISO: no hay entorno gráfico o faltan xterm/imagemagick/xdotool. Se guarda solo el log y se apunta en PENDIENTES.md." >&2
  echo "$PROMPT $CMD"
  bash -c "$CMD" 2>&1 | tee "$TMP/salida"
  RC=${PIPESTATUS[0]}
  escribir_log
  anotar_pendiente "sin entorno gráfico"
  exit "$RC"
fi

# --- Con entorno gráfico: el comando se ejecuta una sola vez, dentro de la xterm.
cat > "$TMP/ejecutar.sh" <<EOF
cd $(printf %q "$PWD")
printf '\033[1;32m%s\033[0m %s\n' $(printf %q "$PROMPT") $(printf %q "$CMD")
bash -c $(printf %q "$CMD") 2>&1 | tee $(printf %q "$TMP/salida")
echo "\${PIPESTATUS[0]}" > $(printf %q "$TMP/rc")
printf '\033[1;32m%s\033[0m ' $(printf %q "$PROMPT")
sleep 3600
EOF

TITULO="captura-$NOMBRE-$$"
xterm -T "$TITULO" -geometry "$GEOMETRIA" -fa 'DejaVu Sans Mono' -fs "$FUENTE" \
      -bg black -fg white -e bash "$TMP/ejecutar.sh" &
XPID=$!

WID=""
for _ in $(seq 1 30); do
  WID="$(xdotool search --name "^${TITULO}\$" 2>/dev/null | head -n1)"
  [[ -n "$WID" ]] && break
  sleep 0.5
done

if [[ -z "$WID" ]]; then
  echo "AVISO: no se ha encontrado la ventana de la terminal. Se apunta como pendiente." >&2
  kill "$XPID" 2>/dev/null
  # El comando puede haberse ejecutado ya dentro de la xterm: se espera un momento al resultado.
  sleep 2
  escribir_log
  anotar_pendiente "no se encontró la ventana"
  [[ -f "$TMP/rc" ]] && exit "$(cat "$TMP/rc")"
  exit 1
fi

FIN_POR_TIEMPO=0
for ((i = 0; i < TIMEOUT; i++)); do
  [[ -f "$TMP/rc" ]] && break
  sleep 1
done
[[ -f "$TMP/rc" ]] || FIN_POR_TIEMPO=1

sleep 1
xdotool windowactivate --sync "$WID" >/dev/null 2>&1 || true
sleep 0.5
import -window "$WID" "$PNG" 2>/dev/null
kill "$XPID" 2>/dev/null
wait "$XPID" 2>/dev/null

escribir_log
cat "$TMP/salida" 2>/dev/null

if [[ ! -s "$PNG" ]]; then
  echo "AVISO: no se ha podido guardar la imagen. Se apunta como pendiente." >&2
  rm -f "$PNG"
  anotar_pendiente "no se pudo guardar la imagen"
else
  DESV="$(identify -format '%[fx:standard_deviation]' "$PNG" 2>/dev/null || echo 1)"
  if awk -v d="$DESV" 'BEGIN { exit !(d < 0.001) }'; then
    echo "AVISO: la imagen ha salido vacía (¿sesión Wayland?). Se descarta y se apunta como pendiente." >&2
    rm -f "$PNG"
    anotar_pendiente "imagen vacía (posible sesión Wayland)"
  else
    echo "Captura guardada: ${PNG#$RAIZ/}"
  fi
fi
echo "Log guardado:     ${LOG#$RAIZ/}"

if [[ "$FIN_POR_TIEMPO" -eq 1 ]]; then
  echo "AVISO: el comando no ha terminado en ${TIMEOUT}s. La captura muestra el estado en ese momento." >&2
  exit 124
fi
exit "$(cat "$TMP/rc")"
