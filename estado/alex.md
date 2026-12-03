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
**Orden de instalación en el entrypoint** (todos los `drush` como `www-data`, nunca como `root`):

1. `drush site:install standard ...` (Drupal 11.4: el perfil `standard` ya no crea `article` ni activa `comment`).
2. `drush recipe core/recipes/article_comment`
3. `drush en cc_sentiment -y` (crea la tabla `cc_sentiment_log` y el usuario `assistent_cc`).
4. `drush php:script herramientas/configurar_comentarios.php` (copiado a la imagen): comentarios sin editor, formulario en página propia, textos en catalán y permisos de comentarios. Se puede ejecutar en cada arranque.
5. Si Ollama no se llama `ollama` en la red: `drush config:set cc_sentiment.settings api_url http://<host>:11434/api/generate -y`.

**Otros puntos:**
- **Ruta del módulo:** `modules/custom/cc_sentiment/` → `/opt/drupal/web/modules/custom/cc_sentiment/`. Desde el 2026-12-03 es la versión simplificada (todo en `cc_sentiment.module`, sin `services.yml`).
- **Drush** tiene que estar en la imagen (`composer require drush/drush`): la imagen oficial no lo trae.
- **Modelo:** `qwen3:0.6b` descargado antes de la primera petición. El módulo usa salida estructurada (campo `format` de `/api/generate`): hace falta una versión reciente de `ollama/ollama` (la `latest` funciona).
- **Permisos de ficheros:** `sites/default/files` tiene que ser de `www-data`. Si un `drush` se ejecuta como `root`, aparecen errores «mkdir(): Permission denied» y partes de la web dejan de funcionar.
- **Tiempo de respuesta:** el proceso es síncrono (4–9 s por comentario en CPU). Si hay un proxy delante (Nginx), su timeout tiene que ser mayor de 90 s.
- **Prueba rápida:** desde la web, en un artículo, «Afegeix un nou comentari» → escribir → «Desa». Al volver al artículo tiene que salir la «Resposta automàtica» de `assistent_cc`, y en `SELECT sentiment, response, status FROM cc_sentiment_log` el estado `ok`.

## Peticiones para Oriol
<!-- Formato: - [ ] fecha · qué hace falta y por qué -->
- [ ] 2026-12-03 · Lee el apartado «0b. Cambios del 2026-12-03» de `CLAUDE.md` (en `main`): enunciado original en `docs/enunciado.md`, plugin simplificado, script de comentarios, `drush` como `www-data`, capturas en Wayland y no cambiar de rama en la carpeta montada.
- [ ] 2026-12-03 · Trae `origin/plugin` a `docker` (versión simplificada) y sigue el «Orden de instalación» de arriba en el entrypoint antes de construir la imagen 1.0.0.
- [ ] 2026-12-03 · El enunciado pide «Dockerfile comentat per un humà» y «docker-compose.yml documentat per un humà», y ahora van sin comentarios (`CLAUDE.md`, punto 0.4). Propuesta: añadir comentarios breves en los ficheros además de la explicación del documento. Decididlo entre los dos.
