# Rol: Oriol · SysAdmin & DevOps · Ejercicio 2 (producto final y test) + Ejercicio 3 (alta disponibilidad) + su parte del Ejercicio 4

Rama de trabajo: `docker`. Los pasos de este fichero están repetidos como lista en `estado/oriol.md`. Márcalos allí con la fecha a medida que los termines.

Mientras Alex no tenga el plugin listo, trabajas con el módulo provisional que ya está en el repositorio (`modules/custom/cc_sentiment/` con solo el `info.yml`). Cuando Alex lo marque como «listo para integrar», pasas a la Fase C.

El `Dockerfile` y los `docker-compose.yml` van **sin comentarios**. Su explicación va en texto en tu documento: el fragmento del fichero (o su captura) y debajo una explicación corta de qué hace cada parte y por qué.

Ficheros de despliegue:
- `Dockerfile`, `.dockerignore` y `docker/` (raíz): la imagen propia.
- `despliegue/test/`: entorno de test (Ejercicio 2), con su `docker-compose.yml`, `.env.example` y `nginx/`.
- `despliegue/produccion/`: entorno de alta disponibilidad (Ejercicio 3), una carpeta por servidor.

---

## Paso 0 · Preparar las máquinas del Ejercicio 3 (obligatorio antes de empezar)

**No empieces la Fase A hasta que este paso esté hecho y marcado en `estado/oriol.md`.**

En la primera sesión, antes de hacer nada más, explícale a Oriol lo siguiente con estas mismas ideas, en castellano y de forma clara:

> El Ejercicio 3 pide desplegar el producto en varios servidores, para que si uno se cae la web siga funcionando. Como mínimo: un servidor con la base de datos, dos con una copia de Drupal cada uno, Ollama, un balanceador que reparta las visitas entre los dos Drupal y almacenamiento compartido (NFS).
>
> Tu máquina actual de ISARD (esta) hará de `srv4`. Necesitas **tres máquinas nuevas**:
>
> | Máquina | Qué tendrá |
> |---|---|
> | `srv1` (nueva) | MariaDB principal y la carpeta compartida (NFS) |
> | `srv2` (nueva) | Drupal con el plugin, copia 1 |
> | `srv3` (nueva) | Drupal con el plugin, copia 2 |
> | `srv4` (esta) | Ollama, el balanceador Nginx y una réplica de la base de datos |
>
> ```
>             Usuario
>                ↓
>    srv4: balanceador Nginx ── Ollama
>           ↙            ↘
>    srv2: Drupal      srv3: Drupal
>           ↘            ↙
>    srv1: MariaDB + NFS  ──→  réplica en srv4
> ```

Después, pídele que haga esto (con el formato «ACCIÓN TUYA:» y paso a paso):

1. En ISARD, crear tres escritorios nuevos con la misma plantilla que esta máquina (Ubuntu con Docker) y llamarlos `srv1`, `srv2` y `srv3`.
2. Conectar las cuatro máquinas (también esta) a **la misma red**, la que os dio el profesor, para que se vean entre ellas.
3. Arrancarlas y decirte la IP de cada una en esa red (con `ip a` en cada máquina).
4. En esta máquina, ejecutar `ssh-keygen` (si no tiene clave; Enter a todo) y después `ssh-copy-id <usuario>@<ip>` para `srv1`, `srv2` y `srv3`. Cada uno pide la contraseña de esa máquina una sola vez.

Avísale también de que:
- las cuatro máquinas solo tienen que estar encendidas cuando se trabaja en el Ejercicio 3 (Fase D), que llega al final;
- si ISARD no le deja crear tantas máquinas, te lo diga: se puede juntar Ollama con la base de datos, pero las dos copias de Drupal tienen que estar en servidores distintos.

Cuando te dé las IPs:
- apúntalas en «IPs de los servidores» de `estado/oriol.md`;
- comprueba el acceso con `ssh <usuario>@<ip> hostname` para cada una → captura `ex3-01-servidores`;
- si funciona, marca el Paso 0 con la fecha, haz commit y empieza la Fase A. Si algún `ssh` falla, dile qué ha fallado y espera a que lo arregle.

---

## Fase A · Imagen Docker propia (Ejercicio 2, Tarea 1)

**A1. Requisitos de la máquina.** Comprueba que existen `docker` (con el plugin `compose`), `git`, `xterm`, `import` (ImageMagick) y `xdotool`, y que hay entorno gráfico (`echo $DISPLAY`).
- Si falta algo → ACCIÓN TUYA: `sudo herramientas/preparar_maquina.sh`.

**A2. `Dockerfile`** en la raíz, con los ficheros auxiliares en `docker/`. Tiene que cubrir los seis puntos que pide el enunciado:

- **Imagen base oficial y ligera**: la del contrato, con una etiqueta concreta y nunca `latest`. Explica en la documentación por qué esa variante.
- **Minimización de capas**: agrupa los `RUN` relacionados con `&&` y limpia las cachés de `apt` y de Composer en la misma capa.
- **`.dockerignore`**: excluye `.git`, `docs/`, `estado/`, `roles/`, `herramientas/`, `despliegue/`, `.claude/`, `*.md`, `.env*` y `docker-compose*.yml`.
- **Permisos y usuario no root**: Apache escucha en el puerto **8080** (cambia `ports.conf` y el *virtual host*) y la imagen acaba con `USER www-data`. Da permisos de escritura solo a las carpetas que lo necesitan (`sites/default/files` y las carpetas de ejecución de Apache).
- **Variables de entorno para lo sensible**: `settings.php` propio (`docker/settings.php`) que lee la base de datos, el `hash_salt` y los *trusted host patterns* con `getenv`. Nada sensible queda escrito en la imagen.
- **Etiquetado**: versiones con etiqueta (`0.1.0`, `1.0.0`) además de `latest`.

Además, para que el plugin quede **preinstalado y activado** con sus **dependencias**:
- Drush instalado con `composer require drush/drush`.
- Módulo copiado con `COPY --chown=www-data:www-data modules/custom/cc_sentiment /opt/drupal/web/modules/custom/cc_sentiment`.
- Script de arranque (`docker/entrypoint.sh`):
  1. espera a que la base de datos responda;
  2. si la base de datos está vacía, instala Drupal (`drush site:install standard`) con los datos de las variables de entorno. Si ya tiene tablas, no reinstala nunca;
  3. activa el módulo (`drush en cc_sentiment -y`);
  4. si existe la variable `OLLAMA_API_URL` u `OLLAMA_MODEL`, aplica su valor con `drush cset cc_sentiment.settings …`;
  5. arranca Apache con `exec`.

**A3. Construir con el módulo provisional.**
- Ejecuta `docker build -t <usuario>/cc-sentiment:0.1.0 .`
- Capturas:
  - `ex2-01-dockerfile` (`cat Dockerfile`)
  - `ex2-02-dockerignore` (`cat .dockerignore`)
  - `ex2-03-build` (las últimas líneas del build)
  - `ex2-04-imagen-creada` (`docker images | grep cc-sentiment`, con el tamaño)
- Comprueba el usuario no root con `docker run --rm --entrypoint id <imagen>` → captura `ex2-05-usuario-no-root`.

**A4. Explicación línea a línea** del `Dockerfile` en la documentación (apartado 1.1), en texto, sin añadir comentarios al fichero.

Commit y `git push origin docker`.

---

## Fase B · Entorno de test en ISARD (Ejercicio 2, Tarea 2)

**B1. `despliegue/test/docker-compose.yml`**, con estos servicios:

| Servicio | Imagen | Notas |
|---|---|---|
| `proxy` | `nginx` (oficial, etiqueta estable `-alpine`) | Proxy inverso: puerto 80 del host → `drupal:8080`. Configuración en `despliegue/test/nginx/default.conf`. |
| `drupal` | `<usuario>/cc-sentiment:<versión>` | Sin puertos publicados. Volumen `drupal_files` para `sites/default/files`. Variables desde `.env`. |
| `db` | `mariadb` (oficial, versión fija) | Volumen `db_data`. |
| `ollama` | `ollama/ollama` (versión fija) | Volumen `ollama_data`. Sin puertos publicados. |
| `ollama-init` | `ollama/ollama` | Un solo uso: `ollama pull qwen3:0.6b` contra `ollama:11434`. |

- Solo el proxy publica puertos.

**B2. `despliegue/test/.env.example`** con todas las variables y valores de ejemplo. El `.env` real lo creas en la máquina (contraseñas aleatorias) y no se sube.

**B3. Desplegar en tu máquina de ISARD.** Desde `despliegue/test/`:
- Ejecuta `docker compose up -d`.
- Capturas:
  - `ex2-06-compose-up` (`docker compose ps`)
  - `ex2-07-modelo-descargado` (`ollama list` dentro del contenedor)
  - `ex2-08-modulo-activado` (`drush pm:list --filter=cc_sentiment` dentro de `drupal`)
  - `ex2-09-drupal-por-proxy` (web: `http://<ip-isard>/`)

**B4. Explicación del compose** en la documentación (apartado 1.4), servicio por servicio, en texto.

Commit y `git push origin docker`.

---

## Fase C · Integración del plugin y pruebas (cuando Alex lo marque como listo)

**C1. Traer el plugin.** Ejecuta `git fetch` y lee `git show origin/plugin:estado/alex.md`. Si pone «Plugin listo para integrar», lee sus «Notas para la integración» y trae el plugin con `git merge origin/plugin`.
- Si hay conflictos en ficheros comunes, resuélvelos conservando los cambios de los dos y explícalo en «Peticiones para Alex».

**C2. Imagen final.**
- Construye `<usuario>/cc-sentiment:1.0.0` y etiquétala también como `latest`.
- → ACCIÓN TUYA: `docker login`.
- Después, `docker push` de las dos etiquetas.
- Capturas:
  - `ex2-10-build-final`
  - `ex2-11-push-dockerhub`
  - `ex2-12-dockerhub-web` (web: la página del repositorio en DockerHub, con las etiquetas)

**C3. Redesplegar el entorno de test con la imagen 1.0.0.** Si la base de datos ya tiene contenido, el `entrypoint` no reinstala, solo activa el módulo.

**C4. Pruebas funcionales** (apartado 1.5), en una tabla con: n.º, prueba, pasos, resultado esperado, resultado obtenido y captura.

| N.º | Prueba | Captura |
|---|---|---|
| P1 | Un usuario comenta un artículo | `ex2-13-p1-comentario` (web) |
| P2 | El texto, el sentimiento y la respuesta quedan en `cc_sentiment_log` | `ex2-14-p2-tabla` |
| P3 | La respuesta automática se ve en el frontal | `ex2-15-p3-respuesta` (web) |
| P4 | Un cambio en el panel de configuración se aplica sin tocar el código | `ex2-16-p4-config` (web) |

Commit y `git push origin docker`.

---

## Fase D · Alta disponibilidad multi-servidor (Ejercicio 3)

Se hace con la imagen `1.0.0` de DockerHub. Arquitectura mínima que pide el enunciado:

| Servidor (VM de ISARD) | Servicios | Carpeta |
|---|---|---|
| `srv1` | MariaDB principal + servidor NFS (almacenamiento compartido) | `despliegue/produccion/srv1-db/` |
| `srv2` | Drupal con el plugin (instancia 1) | `despliegue/produccion/web/` |
| `srv3` | Drupal con el plugin (instancia 2) | `despliegue/produccion/web/` (el mismo fichero) |
| `srv4` (tu máquina de test) | Ollama + balanceador Nginx + réplica de MariaDB | `despliegue/produccion/srv4-ia-lb/` |

**D1. Comprobar las máquinas.** Las máquinas se prepararon en el Paso 0. Enciende `srv1`, `srv2` y `srv3` si están apagadas (→ ACCIÓN TUYA si hace falta) y comprueba que sigues entrando por SSH a todas.

**D2. `srv1`: base de datos y NFS.**
- `docker-compose.yml` con MariaDB (puerto 3306 abierto solo a la red de las VMs), con el log binario activado y un usuario de replicación, todo desde `.env`.
- Script `nfs-setup.sh` que instala `nfs-kernel-server`, crea `/srv/cc/files` y `/srv/cc/modules` (propietario uid 33, `www-data`) y los exporta a la red de las VMs. → ACCIÓN TUYA: ejecutarlo con `sudo` en `srv1`.
- Capturas: `ex3-02-srv1-db` (`docker compose ps`) y `ex3-03-nfs-exports` (`exportfs -v`).

**D3. `srv4`: Ollama, réplica y balanceador.**
- `docker-compose.yml` con:
  - `ollama` (puerto 11434 abierto a la red de las VMs) y `ollama-init` con `qwen3:0.6b`;
  - `db-replica`: MariaDB configurada como réplica de `srv1` (si la replicación no funciona tras tres intentos, documenta el motivo, porque el enunciado la pide «si és possible»);
  - `lb`: Nginx con un `upstream` hacia `srv2:8080` y `srv3:8080`, con `max_fails` y `fail_timeout`, `proxy_next_upstream` y la cabecera de respuesta `X-Servidor: $upstream_addr`, y un `log_format` que guarde `upstream_addr`.
- Capturas: `ex3-04-srv4-servicios` y `ex3-05-replica-estado` (`SHOW REPLICA STATUS\G`, filtrado).

**D4. `srv2` y `srv3`: las dos instancias de Drupal.**
- Un único `despliegue/produccion/web/docker-compose.yml` que se usa en los dos servidores:
  - imagen `<usuario>/cc-sentiment:1.0.0`, puerto 8080;
  - base de datos en `srv1`, `OLLAMA_API_URL=http://<ip-srv4>:11434/api/generate`;
  - el mismo `hash_salt` y las mismas variables en los dos (desde `.env`);
  - volúmenes NFS de `srv1` (driver `local` con `type: nfs`): `/srv/cc/files` → `sites/default/files` (ficheros subidos) y `/srv/cc/modules` → `modules/custom` (ficheros del plugin).
- La primera vez, copia el plugin de la imagen al NFS antes de arrancar (por ejemplo, con un `docker run --rm` que monte el volumen NFS y copie `modules/custom/cc_sentiment`).
- Arranca primero `srv2` (instala Drupal si la base de datos está vacía) y después `srv3` (ve las tablas y no reinstala).
- Capturas: `ex3-06-srv2-drupal` y `ex3-07-srv3-drupal` (`docker compose ps` por SSH), `ex3-08-volumen-nfs` (`df -h` o `mount` dentro del contenedor) y `ex3-09-web-por-balanceador` (web: `http://<ip-srv4>/`).

**D5. Pruebas de tolerancia a fallos** (apartado 2.3), en una tabla con: n.º, prueba, pasos, resultado esperado, resultado obtenido y captura.

| N.º | Prueba | Captura |
|---|---|---|
| HA1 | Con las dos instancias arriba, el balanceador reparte las peticiones (varias `curl -sI` muestran `X-Servidor` alternando) | `ex3-10-ha1-reparto` |
| HA2 | Se para Drupal en `srv2` (`docker compose stop`) y el servicio sigue funcionando | `ex3-11-ha2-parada-srv2` y `ex3-12-ha2-web-sigue` (web) |
| HA3 | El balanceador redistribuye el tráfico: todas las peticiones van a `srv3` (cabeceras y log del Nginx) | `ex3-13-ha3-redistribucion` |
| HA4 | Los datos persisten: un comentario hecho con `srv2` parado (con su sentimiento y respuesta) se ve igual al volver a arrancar `srv2`, y un fichero subido se ve desde las dos instancias | `ex3-14-ha4-datos` y `ex3-15-ha4-web` (web) |

Al acabar, vuelve a arrancar `srv2`.

**D6. Diagrama y procedimiento** (apartados 2.1 y 2.2):
- diagrama de arquitectura final en Mermaid (servidores, servicios, puertos, NFS y replicación);
- procedimiento de despliegue paso a paso, en el orden real en que lo has hecho;
- lista de los ficheros de configuración de todos los servicios (compose, Nginx, NFS) con su ruta en el repositorio.

Commit y `git push origin docker`.

---

## Fase E · Documentación para la memoria y presentación (Ejercicio 4)

**E1. Buenas prácticas del Dockerfile** (apartado 1.2): una tabla con tres columnas (práctica, cómo se aplica y por qué) para los seis puntos del enunciado.

**E2. Arquitectura de despliegue** (apartado 3):
- entorno de test: diagrama Mermaid (proxy → drupal → db / ollama) y descripción del flujo de una petición;
- entorno de producción: resumen de la Fase D, remitiendo a su diagrama.

**E3. Enlace a DockerHub** y el comando para reproducir el despliegue de test desde cero (apartado 1.3).

**E4. Planificación** (apartado 4): una tabla con las tareas de la Parte 2 hechas por Oriol (tarea, fechas de inicio y fin, horas estimadas y responsable), sacada de las fechas de `estado/oriol.md`. Es para pasarla al Gantt y a la herramienta de seguimiento.

**E5. Guion de tu parte del vídeo de la reunión con el cliente** (Ejercicio 4B, apartado 5): máximo 5 minutos, compartiendo tu pantalla. Explica la arquitectura de despliegue (test y producción) y enseña las pruebas de alta disponibilidad.
→ ACCIÓN TUYA: grabar la reunión en Google Meet con Alex.

**E6. Preparación de la defensa** (apartado 6): de 10 a 15 preguntas probables con respuestas cortas, sobre todas las partes del proyecto (también el plugin: léelo en `origin/plugin`).

**E7. Revisión final.**
- Comprueba que cada captura citada existe y viceversa.
- Revisa que `docs/capturas/PENDIENTES.md` esté vacío o avisa de lo que queda.
- Comprueba que el `Dockerfile` y todos los compose están explicados en la documentación.
- Comprueba que no hay ninguna contraseña en el repositorio (`git grep -i -E "pass|token"`).
- Avisa al usuario de que `docker` está listo para el merge a `main`. Hazlo tú cuando el usuario lo pida.
