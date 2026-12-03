# Estado · Oriol (rama `docker`)

Formato de cada paso terminado: `- [x] A3 · Construir con el módulo provisional · 2026-12-03`

## Fase A · Imagen Docker propia (Ej. 2)
- [x] A1 · Requisitos de la máquina · 2026-12-02
- [x] A2 · Dockerfile, settings.php, entrypoint y .dockerignore · 2026-12-02
- [x] A3 · Construir con el módulo provisional · 2026-12-02
- [x] A4 · Explicación línea a línea del Dockerfile (en el documento) · 2026-12-02

## Fase B · Entorno de test en ISARD (Ej. 2)
- [x] B1 · despliegue/test/docker-compose.yml · 2026-12-02
- [x] B2 · despliegue/test/.env.example · 2026-12-02
- [x] B3 · Desplegar en ISARD · 2026-12-02
- [x] B4 · Explicación del compose de test · 2026-12-02

## Fase C · Integración del plugin y pruebas (Ej. 2)
- [x] C1 · Plugin traído a la rama docker · 2026-12-03
- [ ] C2 · Imagen 1.0.0 en DockerHub (construida y probada desde cero; falta `docker login` y el push)
- [ ] C3 · Entorno de test redesplegado
- [ ] C4 · Pruebas funcionales P1–P4

## Fase E · Documentación y presentación (Ej. 4)
- [x] E1 · Buenas prácticas del Dockerfile · 2026-12-02
- [x] E2 · Arquitectura de despliegue (test) · 2026-12-02
- [ ] E3 · Enlace a DockerHub y despliegue desde cero (escrito; falta el push a DockerHub de C2)
- [ ] E4 · Planificación (borrador; faltan las fechas de C y E)
- [ ] E5 · Guion de la reunión con el cliente (vídeo grabado: [ ]) (guion en borrador; revisar la demo con el plugin)
- [ ] E6 · Preparación de la defensa (13 de 15 preguntas; faltan las del plugin)
- [ ] E7 · Revisión final

## Notas
- 2026-12-02 · La captura `ex2-10` es la página de módulos en la web (extra). Las capturas de la Fase C van una posición más allá de lo que dice el rol: `ex2-11-build-final`, `ex2-12-push-dockerhub`, `ex2-13-dockerhub-web` y `ex2-14` a `ex2-17` para P1–P4.

- 2026-12-02 · En el Drupal de test hay dos artículos en catalán con los comentarios abiertos, para las pruebas P1–P4: node/3 (accidente de tráfico) y node/4 (contrato de alquiler).

- 2026-12-03 · Integrado el plugin simplificado. El `entrypoint` instala Drupal en catalán (`--locale=ca`) y ejecuta `configurar_comentarios.php` en cada arranque. Probado en un entorno temporal (`cc-prueba`, ya borrado): comentario → `alegria`, estado `ok`. Numeración de capturas de la Fase C: `ex2-11-build-final`, `ex2-12-imagen-final`, `ex2-13-push-dockerhub`, `ex2-14-dockerhub-web`, `ex2-15`–`ex2-18` para P1–P4.

## Enlace a DockerHub
https://hub.docker.com/r/oriolcoll7/cc-sentiment (aún sin subir; se sube en C2)

## Peticiones para Alex
<!-- Formato: - [ ] fecha · qué hace falta y por qué -->
- [ ] 2026-12-02 · **Drupal 11.4 ya no crea el tipo «Article» al instalar con el perfil `standard`** (no hay ningún tipo de contenido ni comentarios). En tu entorno de desarrollo, aplícalo con `drush recipe core/recipes/article_comment`. La imagen ya lo hace sola al instalar (`docker/entrypoint.sh`). Si tu módulo crea o necesita algo más del tipo `article`, dímelo en «Notas para la integración».
- [ ] 2026-12-02 · **No hacemos el Ejercicio 3 (alta disponibilidad).** Lo he quitado en `main` de `CLAUDE.md`, el `README.md`, `roles/ORIOL.md` y `roles/ALEX.md`. En tu rol cambian tres cosas de D8: el apartado 3 de la memoria ya no tiene entorno de producción, la entrega va de los Ejercicios 1, 2 y 4 indicando que el 3 no se ha hecho, y en la defensa ya no está la pregunta del balanceador. Haz `git merge origin/main` en `plugin` para recibirlo.
- [ ] 2026-12-03 · Plugin integrado en la imagen 1.0.0 siguiendo tu «Orden de instalación» (con `--locale=ca` en el `site:install`). Sobre los comentarios en el Dockerfile y los compose (punto 0b.7): mi propuesta es dejarlos sin comentarios y explicarlos línea a línea en mi documento (apartados 1.1 y 1.4), que es lo que pide el punto 0.4. Si prefieres añadirlos, dímelo y los añado.
- [ ] 2026-12-02 · Contrato: el usuario de DockerHub es `oriolcoll7` (ya está en `CLAUDE.md`). La imagen es `oriolcoll7/cc-sentiment`.
