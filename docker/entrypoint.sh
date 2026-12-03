#!/bin/sh
# Arranque de la imagen cc-sentiment:
# 1) espera a la base de datos, 2) instala Drupal solo si está vacía,
# 3) activa el módulo y configura los comentarios, 4) aplica la configuración
# de Ollama, 5) arranca Apache.
set -e

for var in DB_HOST DB_NAME DB_USER DB_PASSWORD DRUPAL_HASH_SALT; do
  eval "valor=\${$var:-}"
  if [ -z "$valor" ]; then
    echo "[cc-sentiment] Falta la variable de entorno $var" >&2
    exit 1
  fi
done

tablas() {
  php -r '
    try {
      $pdo = new PDO("mysql:host=" . getenv("DB_HOST") . ";port=" . (getenv("DB_PORT") ?: "3306") . ";dbname=" . getenv("DB_NAME"),
                     getenv("DB_USER"), getenv("DB_PASSWORD"), [PDO::ATTR_TIMEOUT => 3]);
      echo $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn();
    } catch (Exception $e) { exit(1); }
  '
}

echo "[cc-sentiment] Esperando a la base de datos en $DB_HOST..."
intentos=0
until num=$(tablas 2>/dev/null); do
  intentos=$((intentos + 1))
  if [ "$intentos" -ge 60 ]; then
    echo "[cc-sentiment] La base de datos no responde" >&2
    exit 1
  fi
  sleep 2
done

if [ "$num" -eq 0 ]; then
  if [ -z "${DRUPAL_ADMIN_PASSWORD:-}" ]; then
    echo "[cc-sentiment] Falta DRUPAL_ADMIN_PASSWORD para instalar Drupal" >&2
    exit 1
  fi
  echo "[cc-sentiment] Base de datos vacía: instalando Drupal"
  drush site:install standard -y \
    --site-name="${DRUPAL_SITE_NAME:-Coll & Capitán Advocats}" \
    --account-name="${DRUPAL_ADMIN_USER:-admin}" \
    --account-pass="$DRUPAL_ADMIN_PASSWORD" \
    --account-mail="${DRUPAL_ADMIN_MAIL:-admin@example.com}" \
    --site-mail="${DRUPAL_ADMIN_MAIL:-admin@example.com}" \
    --locale="${DRUPAL_LOCALE:-ca}"
  echo "[cc-sentiment] Creando el tipo de contenido article con comentarios"
  drush recipe core/recipes/article_comment
else
  echo "[cc-sentiment] Drupal ya instalado ($num tablas): no se reinstala"
fi

echo "[cc-sentiment] Activando el módulo cc_sentiment"
drush en cc_sentiment -y

echo "[cc-sentiment] Configurando los comentarios de los artículos"
drush php:script /opt/drupal/configurar_comentarios.php

if [ -n "${OLLAMA_API_URL:-}" ]; then
  drush cset cc_sentiment.settings api_url "$OLLAMA_API_URL" -y \
    || echo "[cc-sentiment] Aviso: no se ha podido guardar api_url"
fi
if [ -n "${OLLAMA_MODEL:-}" ]; then
  drush cset cc_sentiment.settings model "$OLLAMA_MODEL" -y \
    || echo "[cc-sentiment] Aviso: no se ha podido guardar model"
fi

drush cr

exec "$@"
