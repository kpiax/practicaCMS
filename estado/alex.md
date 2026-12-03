# Estado · Alex (rama `plugin`)

Formato de cada paso terminado: `- [x] A3 · Levantar el entorno · 2026-12-03`

## Fase A · Entorno de desarrollo
- [x] A1 · Requisitos de la máquina · 2026-12-02
- [x] A2 · Revisar el compose de desarrollo · 2026-12-02
- [x] A3 · Levantar el entorno · 2026-12-02
- [x] A4 · Modelo de IA · 2026-12-02
- [x] A5 · Conectividad entre Drupal y Ollama · 2026-12-02
- [x] A6 · Drupal instalado y Drush disponible · 2026-12-02
- [x] A7 · Datos de prueba · 2026-12-02

## Fase B · Captura y configuración
- [x] B1 · info.yml y tabla propia · 2026-12-02
- [x] B2 · Configuración por defecto · 2026-12-02
- [x] B3 · Panel de configuración · 2026-12-02
- [x] B4 · Captura del comentario · 2026-12-02
- [x] B5 · Activar y probar · 2026-12-03

## Fase C · Inteligencia artificial
- [x] C1 · OllamaClient · 2026-12-02
- [x] C2 · Análisis de sentimiento · 2026-12-02
- [x] C3 · Respuesta y publicación · 2026-12-02
- [x] C4 · Errores · 2026-12-02
- [x] C5 · Pruebas · 2026-12-03

## Fase D · Cierre (Ej. 1 y Ej. 4)
- [x] D1 · Justificación del elemento capturado · 2026-12-02
- [x] D2 · Documentación del plugin y anexo de código · 2026-12-02
- [x] D3 · Guion del vídeo de demostración (vídeo grabado: [ ]) · 2026-12-02
- [x] D4 · Entrega a Oriol · 2026-12-02 (falta el push)
- [ ] D5 · Planificación (pasada al Gantt: [ ])
- [ ] D6 · Guion de la reunión con el cliente (vídeo grabado: [ ])
- [ ] D7 · Preparación de la defensa
- [ ] D8 · Ampliación de la memoria y documento de entrega (entregado: [ ])
- [ ] D9 · Revisión final

## Punto de reanudación (si la máquina se apaga)
<!-- Claude actualiza esta sección en cada commit. Al volver, continuar desde aquí. -->
- **Última actualización:** 2026-12-03 · Plugin simplificado y reinstalado (tabla nueva, 22 comentarios de prueba antiguos borrados con permiso). Pruebas nuevas en el nodo 2: cid 63 alegria, 65 enuig, 67 malestar, 69 neutralitat, 71 sorpresa (ok); cid 73 error. Documentación 1.3–2.4 reescrita; capturas de terminal repetidas (ex1-04-b, 05-b, 06-b, 08-b, 10-c). Contraseña de admin cambiada (se la he dado a Alex; no está en el repo).
- **Hecho:** Fases A, B y C completas (Ej. 1 terminado salvo el vídeo). Capturas de terminal válidas: ex1-01..03, ex1-04-b, ex1-05-b, ex1-06-b, ex1-08-b, ex1-10-c.
- **Siguiente:** D7 (defensa), D5 (planificación), D6 (guion reunión) y D8 (memoria y entrega, sin Ejercicio 3). Capturas web: en Wayland `captura_pantalla.sh` no funciona; usar el portal de GNOME (script en el scratchpad de la sesión; propuesto llevarlo a `herramientas/` en main). Hechas ex1-07, 09, 11, 12. Prueba del cambio de configuración: cid 74 (config restaurada).
- **Pendiente de la persona:** `git push origin plugin` (falta credencial de GitHub); iniciar sesión en Drupal (http://localhost:8080/user/login, usuario `admin`).
- **Entorno:** contenedores `cc-*` con `restart: unless-stopped` (vuelven solos). Drush está instalado dentro de `cc-drupal`: se mantiene al reiniciar, se pierde solo si se recrea el contenedor.

## Plugin listo para integrar
Sí (2026-12-02). El código está terminado; solo faltan capturas web de documentación.

## Notas para la integración
<!-- Lo que Oriol tiene que saber o comprobar al meter el módulo en la imagen -->
- **Ruta:** copiar `modules/custom/cc_sentiment/` a `/opt/drupal/web/modules/custom/cc_sentiment/`.
- **api_url:** por defecto `http://ollama:11434/api/generate`. Si el servicio de Ollama tiene otro nombre (o en producción está en srv4), cámbiala después de activar el módulo: `drush config:set cc_sentiment.settings api_url http://<host>:11434/api/generate -y`.
- **Modelo:** `qwen3:0.6b` descargado en Ollama antes de la primera petición. El módulo usa salida estructurada (campo `format` de `/api/generate`): hace falta una versión reciente de `ollama/ollama` (la imagen `latest` funciona).
- **Drush** tiene que estar en la imagen (`composer require drush/drush`): la imagen oficial no lo trae.
- **Drupal 11.4 y el perfil `standard`:** ya no crea el tipo `article` ni activa `comment`. Después de `drush site:install standard` hay que ejecutar `drush recipe core/recipes/article_comment`, y después `drush en cc_sentiment -y` (al arrancar, en el entrypoint).
- **Permisos de comentarios** del rol *authenticated*: `access comments`, `post comments` y `skip comment approval` (`drush role:perm:add authenticated 'access comments,post comments,skip comment approval'`). Para *anonymous*, `access comments`.
- **Versión simplificada (2026-12-03):** el módulo ya no tiene `services.yml` ni clases en `src/` salvo el formulario. Integra la última versión de `origin/plugin`.
- **Tiempo de respuesta:** el proceso es síncrono (4–9 s por comentario en CPU). Si hay un proxy delante (Nginx/HAProxy), su timeout tiene que ser mayor de 90 s.
- **Formulario de comentarios:** en Firefox no aparecía el cuadro de texto (CKEditor 5 del formato `basic_html`). Lo he resuelto limitando `comment_body` de los comentarios a `restricted_html` (sin editor): `drush php:eval '$f = \Drupal\field\Entity\FieldConfig::loadByName("comment", "comment", "comment_body"); $f->setSetting("allowed_formats", ["restricted_html"])->save();'`. Conviene hacerlo también en el entrypoint de la imagen, después de la recipe.
- **Formulario en página propia:** el campo de comentarios de `article` tiene `form_location: false`, para que «Afegeix un nou comentari» abra el formulario en `/comment/reply/node/<nid>/comment` (con el formulario al final de la página, el enlace no bajaba hasta él). Conviene aplicarlo también en la imagen.
- **Prueba rápida:** crear un comentario en un artículo y mirar `SELECT sentiment, response, status FROM cc_sentiment_log`: tiene que salir `ok`.

## Peticiones para Oriol
<!-- Formato: - [ ] fecha · qué hace falta y por qué -->
- [ ] 2026-12-03 · En `main`: `captura_pantalla.sh` ahora funciona en Wayland (usa el portal de GNOME con `herramientas/captura_portal.py`). Haz `git merge origin/main`. En Wayland, deja el navegador delante de la terminal mientras captura.
- [ ] 2026-12-03 · He simplificado el plugin (todo en `cc_sentiment.module`) y cambiado los prompts por defecto. Si ya habías traído `origin/plugin`, vuelve a hacer `git merge origin/plugin` antes de construir la imagen 1.0.0.
- [ ] 2026-12-03 · El enunciado pide «Dockerfile comentat per un humà» y «docker-compose.yml documentat per un humà». Ahora van sin comentarios (`CLAUDE.md`, punto 0.4). Propongo añadir comentarios breves en los ficheros además de la explicación del documento; decididlo entre los dos.
- [ ] 2026-12-02 · Drupal 11.4: el perfil `standard` ya no crea `article` ni activa `comment`. En la imagen/arranque hay que aplicar `drush recipe core/recipes/article_comment` tras `site:install` (o hacerlo en el entrypoint) y dar a *authenticated* `access comments`, `post comments` y `skip comment approval`.
- [ ] 2026-12-02 · La imagen oficial no trae Drush: tiene que ir instalado en la imagen propia (`composer require drush/drush`).
