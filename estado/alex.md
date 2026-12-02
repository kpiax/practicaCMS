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
- [ ] D3 · Guion del vídeo de demostración (vídeo grabado: [ ])
- [ ] D4 · Entrega a Oriol
- [ ] D5 · Planificación (pasada al Gantt: [ ])
- [ ] D6 · Guion de la reunión con el cliente (vídeo grabado: [ ])
- [ ] D7 · Preparación de la defensa
- [ ] D8 · Ampliación de la memoria y documento de entrega (entregado: [ ])
- [ ] D9 · Revisión final

## Punto de reanudación (si la máquina se apaga)
<!-- Claude actualiza esta sección en cada commit. Al volver, continuar desde aquí. -->
- **Última actualización:** 2026-12-03 00:05 · D1 y D2 escritos (apartados 1.2 y 2.1–2.4 del documento).
- **Hecho:** Fase A; B1–B4 y C1–C4 marcados. Capturas de terminal hechas: ex1-01..06, ex1-08, ex1-10 (usar `ex1-10-registro-completo-b`, la primera se partía). Documentación 1.1 y 1.3–1.8 escrita (marcadores `<!-- PENDIENTE captura web -->` donde faltan figuras 8, 9, 11 y 12). Prueba C5 en el nodo 2: cid 21 alegria, 23 enuig, 25 neutralitat (ok); cid 27 error (C4).
- **Pruebas de prompts (para documentar en 1.5 y 1.8):** prompt original del rol → casi siempre `neutralitat` (1/5). Con `think: true` 3–4/5 pero 6–15 s. Con criterios + ejemplos + `format` (enum) + temperatura 0 → 5/7 estable, ~2–3 s. Quitar «si no és clar, respon neutralitat» fue clave. `malestar` nunca se detecta (sale `neutralitat`): limitación de qwen3:0.6b. Prompt de respuesta original copiaba palabras de las instrucciones («M'empàtic…»); con ejemplos de respuesta queda bien.
- **Siguiente:** capturas web (ex1-07 → Fig. 8 en 1.4; ex1-09 → Fig. 9 en 1.7; ex1-11 → Fig. 11; ex1-12 → Fig. 12), luego marcar B5 y C5. Sin sesión de Drupal, seguir con D3 (guion del vídeo, apartado 4), D4 (notas de integración: Ollama con `format`, recipe article_comment, Drush, permisos) y D7.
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
