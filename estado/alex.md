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

## Plugin listo para integrar
No

## Notas para la integración
<!-- Lo que Oriol tiene que saber o comprobar al meter el módulo en la imagen -->

## Peticiones para Oriol
<!-- Formato: - [ ] fecha · qué hace falta y por qué -->
- [ ] 2026-12-02 · Drupal 11.4: el perfil `standard` ya no crea `article` ni activa `comment`. En la imagen/arranque hay que aplicar `drush recipe core/recipes/article_comment` tras `site:install` (o hacerlo en el entrypoint) y dar a *authenticated* `access comments`, `post comments` y `skip comment approval`.
- [ ] 2026-12-02 · La imagen oficial no trae Drush: tiene que ir instalado en la imagen propia (`composer require drush/drush`).
