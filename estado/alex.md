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
- **Última actualización:** 2026-12-02 23:15
- **Hecho:** Fase A completa. Módulo escrito (captura, panel, OllamaClient, análisis, respuesta, errores). Activado y probado: los comentarios se capturan y se publica la respuesta. Capturas ex1-01..06 y ex1-08 hechas.
- **En curso:** C2. Con el prompt del rol y `think: false`, qwen3:0.6b responde casi siempre `neutralitat`. Pruebas hechas (5 comentarios de tono conocido): prompt del rol 1/5; prompt con criterios por etiqueta + `format` con `enum` de etiquetas 3/5 (~2 s); `think: true` 3–4/5 pero 6–15 s. Siguiente: elegir la variante (probar criterios + ejemplos + `enum`, temperatura 0), aplicarla en `OllamaClient`/`SentimentProcessor` y en `config/install`, `drush config:import` del nuevo prompt o reinstalar el módulo (borra la tabla: solo datos de prueba), y documentarlo como problema.
- **Pendiente después:** B5/C5 capturas web ex1-07, ex1-09, ex1-11 (Alex tiene que iniciar sesión en Drupal en el navegador), ex1-10 y ex1-12; documentar 1.3–1.8; marcar B y C; commit.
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
