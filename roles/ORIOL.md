# Rol: Oriol · Ejercicio 2 (producto final y entorno de test) + documentación de despliegue

Rama de trabajo: `docker`. Los pasos de este fichero están repetidos como lista en `estado/oriol.md`. Márcalos allí con la fecha a medida que los termines.

Mientras Alex no tenga el plugin listo, trabajas con el módulo provisional que ya está en el repositorio (`modules/custom/cc_sentiment/` con solo el `info.yml`). Cuando Alex lo marque como «listo para integrar», pasas a la Fase C.

Escribe tú los comentarios del `Dockerfile` y de los `docker-compose*.yml`, claros y explicando el porqué de cada instrucción, y explícalo también en la documentación. El entorno común para levantar los programas es `docker-compose.yml` (raíz, ya comentado); tu compose de test es `docker-compose.test.yml`.

---

## Fase A · Imagen Docker propia (Tarea 1)

**A1. Requisitos de la máquina.** Comprueba que existen `docker` (con el plugin `compose`), `git`, `xterm`, `import` (ImageMagick) y `xdotool`, y que hay entorno gráfico (`echo $DISPLAY`).
- Si falta algo → ACCIÓN TUYA: `sudo herramientas/preparar_maquina.sh`.

**A2. `Dockerfile`** en la raíz, con los ficheros auxiliares en `docker/`. Requisitos:

- **Imagen base oficial**: la del contrato, con una etiqueta concreta y nunca `latest`. Explica en la documentación por qué esa variante y no otra más pesada o más ligera.
- **Drush** instalado con `composer require drush/drush`, en la misma instrucción `RUN` en la que se limpian las cachés de Composer.
- **Módulo** copiado con `COPY --chown=www-data:www-data modules/custom/cc_sentiment /opt/drupal/web/modules/custom/cc_sentiment`.
- **`settings.php` propio** (`docker/settings.php`). Lee la base de datos, el `hash_salt` y los *trusted host patterns* de variables de entorno (`getenv`). Nada sensible queda escrito en la imagen.
- **Script de arranque** (`docker/entrypoint.sh`):
  1. espera a que la base de datos responda;
  2. si la base de datos está vacía, instala Drupal (`drush site:install standard`) con los datos de las variables de entorno. Si ya tiene tablas, no reinstala nunca;
  3. activa el módulo (`drush en cc_sentiment -y`);
  4. si existe la variable `OLLAMA_API_URL` u `OLLAMA_MODEL`, aplica su valor con `drush cset cc_sentiment.settings …`;
  5. arranca Apache con `exec`.
- **Usuario no root**: Apache escucha en el puerto **8080** (cambia `ports.conf` y el *virtual host*) y la imagen acaba con `USER www-data`. Comprueba qué carpetas necesitan escritura (`sites/default/files`) y dales permisos solo a esas.
- **Capas mínimas**: agrupa los `RUN` relacionados con `&&` y limpia las cachés de `apt` y de Composer en la misma capa.
- **Etiquetas OCI** (`LABEL org.opencontainers.image.title`, `.version`, `.authors`, `.source`).
- **`HEALTHCHECK`** contra `http://localhost:8080/`.
- **`.dockerignore`**: excluye `.git`, `docs/`, `estado/`, `roles/`, `herramientas/`, `.claude/`, `*.md`, `.env*` y `docker-compose*.yml`.

**A3. Construir con el módulo provisional.**
- Ejecuta `docker build -t <usuario>/cc-sentiment:0.1.0 .`
- Capturas:
  - `ex2-01-dockerfile` (`cat Dockerfile`)
  - `ex2-02-dockerignore` (`cat .dockerignore`)
  - `ex2-03-build` (las últimas líneas del build)
  - `ex2-04-imagen-creada` (`docker images | grep cc-sentiment`, con el tamaño)
- Comprueba el usuario no root con `docker run --rm --entrypoint id <imagen>` → captura `ex2-05-usuario-no-root`.

**A4. Explicación línea a línea** del `Dockerfile` en la documentación (apartado 1.1). Después:
- Comenta el `Dockerfile` instrucción por instrucción, de acuerdo con esa explicación.

Commit y `git push origin docker`.

---

## Fase B · Entorno de test en ISARD (Tarea 2)

**B1. `docker-compose.test.yml`**, con estos servicios:

| Servicio | Imagen | Notas |
|---|---|---|
| `proxy` | `nginx` (oficial, etiqueta estable con `-alpine`) | Proxy inverso: puerto 80 del host → `drupal:8080`. Configuración en `docker/nginx/default.conf`, con las cabeceras `X-Forwarded-*` y un `client_max_body_size` razonable. |
| `drupal` | `<usuario>/cc-sentiment:<versión>` | Sin puertos publicados. Volumen `drupal_files` para `sites/default/files`. Variables desde `.env`. |
| `db` | `mariadb` (oficial, versión LTS fija) | Volumen `db_data`, `healthcheck` con `healthcheck.sh --connect`. |
| `ollama` | `ollama/ollama` (versión fija) | Volumen `ollama_data`. Sin puertos publicados. |
| `ollama-init` | `ollama/ollama` | Servicio de un solo uso: hace `ollama pull qwen3:0.6b` contra `ollama:11434` y acaba. |

- Usa `depends_on` con `condition: service_healthy` o `service_completed_successfully`, según el servicio.
- Pon `restart: unless-stopped` en los servicios permanentes.
- Usa una red interna; solo el proxy publica puertos.

**B2. `.env.example`** con todas las variables y valores de ejemplo, sin datos reales. El `.env` real lo creas en la máquina y no se sube.

**B3. Desplegar en la máquina de ISARD.**
- Ejecuta `docker compose -f docker-compose.test.yml up -d`.
- Capturas:
  - `ex2-06-compose-up` (`docker compose -f docker-compose.test.yml ps`)
  - `ex2-07-modelo-descargado` (`ollama list` dentro del contenedor)
  - `ex2-08-modulo-activado` (`drush pm:list --filter=cc_sentiment` dentro de `drupal`)
  - `ex2-09-drupal-por-proxy` (web: `http://<ip-isard>/`)
  - `ex2-10-volumenes-y-red` (`docker volume ls` y `docker network ls`, filtrados)

**B4. Explicación del compose** en la documentación (apartado 1.4). Después:
- Comenta `docker-compose.test.yml` servicio por servicio, de acuerdo con esa explicación.

Commit y `git push origin docker`.

---

## Fase C · Integración del plugin (cuando Alex lo marque como listo)

**C1. Comprobar el estado de Alex.** Ejecuta `git fetch` y lee `git show origin/plugin:estado/alex.md`. Si pone «Plugin listo para integrar», lee sus «Notas para la integración».
- Trae el plugin a tu rama con `git merge origin/plugin`. No hace falta esperar al merge a `main`.
- Si hay conflictos en ficheros comunes, resuélvelos conservando los cambios de los dos y explícalo en «Peticiones para Alex».

**C2. Imagen final.**
- Construye `<usuario>/cc-sentiment:1.0.0` y etiquétala también como `latest`.
- → ACCIÓN TUYA: `docker login`.
- Después, `docker push` de las dos etiquetas.
- Capturas:
  - `ex2-11-build-final`
  - `ex2-12-push-dockerhub`
  - `ex2-13-dockerhub-web` (web: la página del repositorio en DockerHub, con las etiquetas)

**C3. Redesplegar el entorno de test con la imagen 1.0.0.** Cuidado: si la base de datos ya tiene contenido, el `entrypoint` no reinstala, solo activa el módulo.

**C4. Pruebas funcionales.** Documéntalas en una tabla (apartado 1.5) con estas columnas: n.º, prueba, pasos, resultado esperado, resultado obtenido y captura.

| N.º | Prueba | Captura |
|---|---|---|
| P1 | Un usuario comenta un artículo | `ex2-14-p1-comentario` (web) |
| P2 | El texto, el sentimiento y la respuesta quedan en `cc_sentiment_log` | `ex2-15-p2-tabla` |
| P3 | La respuesta automática se ve en el frontal | `ex2-16-p3-respuesta` (web) |
| P4 | Un cambio en el panel de configuración se aplica sin tocar el código | `ex2-17-p4-config` (web) |
| P5 | Tras `docker compose restart`, los datos siguen ahí | `ex2-18-p5-persistencia` |
| P6 | Con `ollama` parado, el comentario se guarda y la fila queda en `error`; al levantarlo vuelve a funcionar | `ex2-19-p6-ollama-caido` |

Commit y `git push origin docker`.

**C5. Merge final.** Cuando las pruebas pasen, avisa al usuario de que `docker` está listo para el merge a `main`. Hazlo tú cuando el usuario lo pida.

---

## Fase D · Documentación para la memoria

**D1. Buenas prácticas del Dockerfile** (apartado 1.2): una tabla con tres columnas (práctica, cómo se aplica y por qué). Tiene que cubrir los seis puntos del enunciado:
- imagen base oficial y ligera;
- minimización de capas;
- `.dockerignore`;
- permisos y usuario no root;
- variables de entorno para los datos sensibles;
- etiquetado.

**D2. Arquitectura del entorno de test** (apartado 2.1): un diagrama Mermaid (proxy → drupal → db / ollama, con los volúmenes y la red) y una descripción del flujo de una petición.

**D3. Enlace a DockerHub** y el comando para reproducir el despliegue desde cero (apartado 1.3).

**D4. Planificación** (apartado 3): una tabla con las tareas de la Parte 2 hechas por Oriol (tarea, fechas de inicio y fin, horas estimadas y responsable), sacada de las fechas de `estado/oriol.md`. Es para pasarla al Gantt.

**D5. Preparación de la defensa** (apartado 4): de 10 a 15 preguntas probables con respuestas cortas, sobre el despliegue y también sobre el plugin (léelo en `origin/plugin`).
- Ejemplos: por qué Apache en el 8080, qué pasa si se borra el volumen de la base de datos, por qué un servicio `ollama-init`, cómo funciona el plugin y qué pasa si Ollama no responde.

**D6. Revisión final.**
- Comprueba que cada captura citada existe y viceversa.
- Revisa que `docs/capturas/PENDIENTES.md` esté vacío o avisa de lo que queda.
- Comprueba que el `Dockerfile` y los compose están comentados.
- Comprueba que no hay ninguna contraseña en el repositorio (`git grep -i -E "pass|token"`).
