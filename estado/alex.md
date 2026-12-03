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
- [ ] B5 · Activar y probar

## Fase C · Inteligencia artificial
- [x] C1 · OllamaClient · 2026-12-02
- [x] C2 · Análisis de sentimiento · 2026-12-02
- [x] C3 · Respuesta y publicación · 2026-12-02
- [x] C4 · Errores · 2026-12-02
- [ ] C5 · Pruebas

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
- **Última actualización:** 2026-12-03 · Plugin simplificado (todo en `cc_sentiment.module`, sin servicios ni State API) y prompts nuevos: 5/5 sentimientos en la prueba (cid 52–60, registros 17–21), error ok (cid 62, registro 22). **Falta actualizar la documentación (1.4–1.8, apartado 2 y anexo) y repetir las capturas ex1-04 y ex1-10 con sufijo -b.**
- **Hecho:** Fase A; B1–B4 y C1–C4 marcados. Capturas de terminal hechas: ex1-01..06, ex1-08, ex1-10 (usar `ex1-10-registro-completo-b`, la primera se partía). Documentación 1.1 y 1.3–1.8 escrita (marcadores `<!-- PENDIENTE captura web -->` donde faltan figuras 8, 9, 11 y 12). Prueba C5 en el nodo 2: cid 21 alegria, 23 enuig, 25 neutralitat (ok); cid 27 error (C4).
- **Pruebas de prompts (para documentar en 1.5 y 1.8):** prompt original del rol → casi siempre `neutralitat` (1/5). Con `think: true` 3–4/5 pero 6–15 s. Con criterios + ejemplos + `format` (enum) + temperatura 0 → 5/7 estable, ~2–3 s. Quitar «si no és clar, respon neutralitat» fue clave. `malestar` nunca se detecta (sale `neutralitat`): limitación de qwen3:0.6b. Prompt de respuesta original copiaba palabras de las instrucciones («M'empàtic…»); con ejemplos de respuesta queda bien.
- **Siguiente:** capturas web (ex1-07 → Fig. 8 en 1.4; ex1-09 → Fig. 9 en 1.7; ex1-11 → Fig. 11; ex1-12 → Fig. 12), luego marcar B5 y C5. Sin sesión de Drupal, seguir con D7 (preguntas de la defensa, apartado 5; leer `git show origin/docker:docs/documentacion-oriol.md`). D5, D6 y D8 dependen del avance de Oriol.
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
- **Tiempo de respuesta:** el proceso es síncrono (2–11 s por comentario en CPU). Si hay un proxy delante (Nginx/HAProxy), su timeout tiene que ser mayor de 90 s.
- **Prueba rápida:** crear un comentario en un artículo y mirar `SELECT sentiment, response, status FROM cc_sentiment_log`: tiene que salir `ok`.

## Peticiones para Oriol
<!-- Formato: - [ ] fecha · qué hace falta y por qué -->
- [ ] 2026-12-02 · Drupal 11.4: el perfil `standard` ya no crea `article` ni activa `comment`. En la imagen/arranque hay que aplicar `drush recipe core/recipes/article_comment` tras `site:install` (o hacerlo en el entrypoint) y dar a *authenticated* `access comments`, `post comments` y `skip comment approval`.
- [ ] 2026-12-02 · La imagen oficial no trae Drush: tiene que ir instalado en la imagen propia (`composer require drush/drush`).
