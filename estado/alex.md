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
- [ ] B1 · info.yml y tabla propia
- [ ] B2 · Configuración por defecto
- [ ] B3 · Panel de configuración
- [ ] B4 · Captura del comentario
- [ ] B5 · Activar y probar

## Fase C · Inteligencia artificial
- [ ] C1 · OllamaClient
- [ ] C2 · Análisis de sentimiento
- [ ] C3 · Respuesta y publicación
- [ ] C4 · Errores
- [ ] C5 · Pruebas

## Fase D · Cierre (Ej. 1 y Ej. 4)
- [ ] D1 · Justificación del elemento capturado
- [ ] D2 · Documentación del plugin y anexo de código
- [ ] D3 · Guion del vídeo de demostración (vídeo grabado: [ ])
- [ ] D4 · Entrega a Oriol
- [ ] D5 · Planificación (pasada al Gantt: [ ])
- [ ] D6 · Guion de la reunión con el cliente (vídeo grabado: [ ])
- [ ] D7 · Preparación de la defensa
- [ ] D8 · Ampliación de la memoria y documento de entrega (entregado: [ ])
- [ ] D9 · Revisión final

## Punto de reanudación (si la máquina se apaga)
<!-- Claude actualiza esta sección en cada commit. Al volver, continuar desde aquí. -->
- **Última actualización:** 2026-12-02 23:45
- **Hecho:** Fase A. Módulo completo (B1–B4, C1–C4) y probado. Capturas ex1-01..06 y ex1-08. Prompts definitivos en `config/install` y en la config activa. Prueba C5 en el nodo 2: cid 21 alegria, cid 23 enuig, cid 25 neutralitat (respuestas publicadas, status ok). Prueba C4: cid 27 con api_url falsa → fila 4 en `error`, comentario guardado, error en el log.
- **Pruebas de prompts (para documentar en 1.5 y 1.8):** prompt original del rol → casi siempre `neutralitat` (1/5). Con `think: true` 3–4/5 pero 6–15 s. Con criterios + ejemplos + `format` (enum) + temperatura 0 → 5/7 estable, ~2–3 s. Quitar «si no és clar, respon neutralitat» fue clave. `malestar` nunca se detecta (sale `neutralitat`): limitación de qwen3:0.6b. Prompt de respuesta original copiaba palabras de las instrucciones («M'empàtic…»); con ejemplos de respuesta queda bien.
- **Siguiente:** captura ex1-10 (SELECT de la tabla), documentar 1.3–1.8, marcar B1–B4 y C1–C4 en el estado, commit. Luego capturas web (ex1-07, ex1-09, ex1-11) y ex1-12 cuando Alex inicie sesión en Drupal; ex1-11/12: cambiar en el panel una etiqueta o el modelo y demostrar el efecto con un comentario nuevo.
- **Pendiente de la persona:** `git push origin plugin` (falta credencial de GitHub); iniciar sesión en Drupal (http://localhost:8080/user/login, usuario `admin`).
- **Entorno:** contenedores `cc-*` con `restart: unless-stopped` (vuelven solos). Drush está instalado dentro de `cc-drupal`: se mantiene al reiniciar, se pierde solo si se recrea el contenedor.

## Plugin listo para integrar
No

## Notas para la integración
<!-- Lo que Oriol tiene que saber o comprobar al meter el módulo en la imagen -->

## Peticiones para Oriol
<!-- Formato: - [ ] fecha · qué hace falta y por qué -->
- [ ] 2026-12-02 · Drupal 11.4: el perfil `standard` ya no crea `article` ni activa `comment`. En la imagen/arranque hay que aplicar `drush recipe core/recipes/article_comment` tras `site:install` (o hacerlo en el entrypoint) y dar a *authenticated* `access comments`, `post comments` y `skip comment approval`.
- [ ] 2026-12-02 · La imagen oficial no trae Drush: tiene que ir instalado en la imagen propia (`composer require drush/drush`).
