# Documentación técnica · Producto final y entorno de test

**Práctica:** AP04 · Evolutivo y despliegue del CMS (parte 2)
**Proyecto:** Coll & Capitán Advocats · Drupal
**Autor:** <RELLENAR: nombre y apellidos> · **Grupo:** <RELLENAR> · **Fecha:** <RELLENAR>
**Rol:** SysAdmin & DevOps

---

## 1. Ejercicio 2 · Despliegue del producto final

### 1.1 Dockerfile: decisiones y explicación línea a línea

Hemos creado una imagen propia, `oriolcoll7/cc-sentiment`, que contiene Drupal 11, Drush y el módulo `cc_sentiment`. Al arrancar, instala Drupal si hace falta y activa el módulo. Para construirla usamos cuatro ficheros:

| Fichero | Para qué sirve |
|---|---|
| `Dockerfile` | Receta de la imagen. |
| `.dockerignore` | Lista de lo que no se envía a Docker al construir. |
| `docker/settings.php` | Configuración de Drupal, que lee los datos sensibles de variables de entorno. |
| `docker/entrypoint.sh` | Script de arranque del contenedor. |

#### Requisitos de la máquina

Antes de empezar hemos comprobado que la máquina de ISARD tiene `docker` con el plugin `compose` (versión 2.40), `git`, `xterm`, `import` y `xdotool`, y que hay entorno gráfico (`DISPLAY=:0`). No ha hecho falta instalar nada.

#### El Dockerfile

![Figura 1. Contenido del Dockerfile](capturas/ex2-01-dockerfile-c.png)
*Figura 1. Contenido del Dockerfile.*

Explicación línea a línea:

```dockerfile
FROM drupal:11-apache
```
Partimos de la imagen oficial de Drupal en su versión 11 con Apache. Es la del contrato del proyecto. Usamos la etiqueta `11-apache` y no `latest`: así siempre recibimos Drupal 11 con sus parches de seguridad, pero nunca un salto a Drupal 12 que podría romper el módulo. Elegimos la variante Apache porque trae el servidor web y PHP en un solo contenedor. La variante `fpm` necesitaría un segundo contenedor con un servidor web. Por debajo, la imagen usa Debian 13 y PHP 8.5, y ya incluye Composer.

```dockerfile
LABEL org.opencontainers.image.title="cc-sentiment" \
      org.opencontainers.image.description="..." \
      org.opencontainers.image.vendor="Coll & Capitán Advocats"
```
Etiquetas de metadatos con el formato estándar OCI. Sirven para saber qué es la imagen y de quién es, sin tener que abrirla.

```dockerfile
ENV PATH="/opt/drupal/vendor/bin:${PATH}" \
    COMPOSER_ALLOW_SUPERUSER=1
```
Añadimos la carpeta de los ejecutables de Composer al `PATH`, para poder escribir `drush` sin la ruta completa. La segunda variable evita el aviso de Composer cuando se ejecuta como root, que solo ocurre durante la construcción.

```dockerfile
WORKDIR /opt/drupal
```
Carpeta de trabajo: la raíz del proyecto Drupal. Los comandos siguientes usan rutas relativas a ella.

```dockerfile
RUN apt-get update \
    && apt-get install -y --no-install-recommends mariadb-client \
    && rm -rf /var/lib/apt/lists/* \
    && composer require --no-interaction --no-progress drush/drush:^13 \
    && composer clear-cache \
    && sed -i 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf \
    && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:8080>/' /etc/apache2/sites-available/000-default.conf \
    && echo 'ServerName localhost' > /etc/apache2/conf-enabled/servername.conf \
    && mkdir -p web/sites/default/files config/sync web/modules/custom \
    && chown -R root:root web/sites/default \
    && chown -R www-data:www-data web/sites/default/files config/sync /var/run/apache2 /var/lock/apache2 /var/log/apache2
```
Todo va en un solo `RUN` para crear una sola capa. Si borrásemos las cachés en otra capa, seguirían ocupando espacio en la imagen.
- Instalamos el cliente de MariaDB, que Drush necesita para trabajar con la base de datos. `--no-install-recommends` evita paquetes que no hacen falta. En la misma capa borramos la lista de paquetes de `apt`.
- Instalamos **Drush 13**, la versión compatible con Drupal 11, y vaciamos la caché de Composer.
- Cambiamos Apache para que escuche en el **puerto 8080** (en `ports.conf` y en el *virtual host*). Un usuario sin privilegios no puede abrir puertos por debajo del 1024.
- Fijamos `ServerName` para quitar el aviso AH00558 de Apache en los logs.
- Creamos las carpetas `files` (ficheros subidos), `config/sync` (configuración de Drupal) y `modules/custom`.
- Permisos: `sites/default` pasa a ser de root, así que el servidor web no puede modificar su configuración. Solo damos escritura a `www-data` en lo que la necesita: `files`, `config/sync` y las carpetas de ejecución de Apache (PID, *lock* y logs).

```dockerfile
COPY --chown=root:root docker/settings.php web/sites/default/settings.php
COPY --chown=root:root docker/entrypoint.sh /usr/local/bin/cc-entrypoint.sh
```
Copiamos nuestro `settings.php` y el script de arranque. Los dos son de root: `www-data` puede leerlos y ejecutarlos, pero no modificarlos.

```dockerfile
COPY --chown=root:root herramientas/configurar_comentarios.php /opt/drupal/configurar_comentarios.php
```
Copiamos el script de Alex que deja los comentarios de los artículos listos para usarse desde la web: cuadro de texto sin editor, formulario en una página propia, textos en catalán y permisos. El `entrypoint` lo ejecuta en cada arranque.

```dockerfile
COPY --chown=www-data:www-data modules/custom/cc_sentiment /opt/drupal/web/modules/custom/cc_sentiment
```
Copiamos el módulo `cc_sentiment` en su carpeta de Drupal. Así queda preinstalado en la imagen. Va al final porque es lo que más cambia: si lo modificamos, Docker reutiliza todas las capas anteriores y la reconstrucción tarda pocos segundos.

```dockerfile
USER www-data
```
A partir de aquí el contenedor se ejecuta con el usuario sin privilegios `www-data` (uid 33), nunca como root.

```dockerfile
EXPOSE 8080
```
Indica en qué puerto escucha la imagen.

```dockerfile
ENTRYPOINT ["cc-entrypoint.sh"]
CMD ["apache2-foreground"]
```
Al arrancar se ejecuta nuestro script, que prepara Drupal y al final lanza el `CMD`, es decir, Apache en primer plano.

#### Configuración con variables de entorno (`docker/settings.php`)

En la imagen no hay ninguna contraseña. `settings.php` lee con `getenv()` estas variables:

| Variable | Uso |
|---|---|
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` | Conexión a MariaDB. |
| `DRUPAL_HASH_SALT` | Clave interna de Drupal para firmar sesiones y enlaces. |
| `DRUPAL_TRUSTED_HOSTS` | Dominios permitidos (*trusted host patterns*), separados por comas. |
| `DRUPAL_REVERSE_PROXY` | Si tiene valor, Drupal acepta las cabeceras del proxy inverso. |

#### Script de arranque (`docker/entrypoint.sh`)

Cada vez que arranca el contenedor, el script hace lo siguiente:

1. Comprueba que existen las variables obligatorias. Si falta alguna, se para con un mensaje claro.
2. Espera a que MariaDB responda (hasta 2 minutos) y cuenta las tablas de la base de datos.
3. Si la base de datos está vacía, instala Drupal con `drush site:install standard`. Los datos del administrador salen de las variables `DRUPAL_ADMIN_*`. Si ya hay tablas, **no reinstala nunca**, para no perder datos.
   La instalación se hace en catalán (`--locale=ca`, o el idioma de la variable `DRUPAL_LOCALE`), porque los textos que ven los clientes del despacho van en catalán.
   Después de instalar aplica la *recipe* `core/recipes/article_comment`, que crea el tipo de contenido «Article» con comentarios. Desde Drupal 11.4 el perfil `standard` ya no lo crea, y el módulo trabaja con los comentarios de los artículos.
4. Activa el módulo con `drush en cc_sentiment -y` y ejecuta `drush php:script /opt/drupal/configurar_comentarios.php`. El script se puede repetir sin problema, así que lo ejecutamos en cada arranque.
5. Si existen `OLLAMA_API_URL` u `OLLAMA_MODEL`, guarda su valor en `cc_sentiment.settings` con `drush cset`.
6. Vacía la caché de Drupal y arranca Apache con `exec`. Así Apache pasa a ser el proceso principal del contenedor y recibe directamente las señales de parada.

#### `.dockerignore`

![Figura 2. Contenido del .dockerignore](capturas/ex2-02-dockerignore-b.png)
*Figura 2. Contenido del .dockerignore.*

Excluimos todo lo que la imagen no necesita: el repositorio git, la documentación, los ficheros de estado y de roles, las herramientas de captura, los ficheros de despliegue, los compose, los temas y, sobre todo, los `.env` con contraseñas. La línea `!herramientas/configurar_comentarios.php` es una excepción: de toda la carpeta `herramientas/`, solo ese script entra en la imagen. Así el contexto de construcción es más pequeño y nunca entra en la imagen nada sensible.

#### Construcción con el módulo provisional

Hemos construido la imagen con la versión `0.1.0`, que lleva el módulo provisional (solo el `info.yml`):

```bash
docker build -t oriolcoll7/cc-sentiment:0.1.0 .
```

![Figura 3. Últimas líneas de la construcción de la imagen](capturas/ex2-03-build-b.png)
*Figura 3. Últimas líneas de la construcción de la imagen.*

![Figura 4. Imagen creada y su tamaño](capturas/ex2-04-imagen-creada-b.png)
*Figura 4. Imagen creada y su tamaño.*

La imagen ocupa 238 MB comprimida (1,12 GB en disco), casi lo mismo que la imagen base (225 MB). Drush y el cliente de MariaDB solo añaden unos 13 MB.

Hemos comprobado que el contenedor se ejecuta con un usuario sin privilegios:

```bash
docker run --rm --entrypoint id oriolcoll7/cc-sentiment:0.1.0
```

![Figura 5. El contenedor se ejecuta como www-data](capturas/ex2-05-usuario-no-root-b.png)
*Figura 5. El contenedor se ejecuta como www-data (uid 33) y no como root.*

Antes de seguir, hemos probado la imagen con una MariaDB temporal. Ha instalado Drupal, ha activado `cc_sentiment`, ha guardado `api_url` y `model`, y la web ha respondido con un código 200 en el puerto 8080. Al reiniciar el contenedor ha mostrado «Drupal ya instalado (60 tablas): no se reinstala». También hemos comprobado que `www-data` no puede modificar `settings.php` y que sí puede escribir en `files`.

#### Problemas encontrados

- **`COPY --chmod` no funciona.** La primera construcción falló con «the --chmod option requires BuildKit». El Docker de ISARD usa el constructor clásico. Lo hemos resuelto quitando `--chmod` y guardando los permisos en el propio repositorio (`entrypoint.sh` con 755), porque `COPY` los conserva.
- **Capturas cortadas.** La pantalla de la máquina mide 960 px de ancho. Con la letra por defecto, las líneas largas del Dockerfile se cortaban. Hemos añadido a `herramientas/captura.sh` la opción `CAPTURA_FUENTE` y hemos repetido las capturas con letra 9 (sufijo `-b`).

### 1.2 Buenas prácticas aplicadas

| Práctica | Cómo se aplica | Por qué |
|---|---|---|
| Imagen base oficial y ligera | `FROM drupal:11-apache`: imagen oficial, con la versión mayor fija y nunca `latest`. | La oficial está mantenida y recibe parches de seguridad. Fijar el 11 evita un salto a Drupal 12 sin control. La variante Apache trae servidor web y PHP en un solo contenedor. |
| Minimización de capas | Un solo `RUN` con `&&` que instala, configura y limpia las cachés de `apt` y Composer en la misma capa. El módulo se copia al final. | Menos capas y una imagen más pequeña (solo 13 MB más que la base). Si cambia el módulo, se reutiliza la caché de todo lo anterior. |
| `.dockerignore` | Excluye `.git`, `docs/`, `estado/`, `roles/`, `herramientas/`, `despliegue/`, `.claude/`, `*.md`, `.env*`, los compose y `themes/`. | El contexto de construcción es más pequeño y nunca entran en la imagen ficheros con contraseñas ni ficheros que no hacen falta. |
| Permisos y usuario no root | Apache en el puerto 8080, `USER www-data` y escritura solo en `files`, `config/sync` y las carpetas de Apache. `settings.php` es de root. | Si alguien atacase la web, no tendría permisos de root dentro del contenedor ni podría modificar la configuración de Drupal. |
| Variables de entorno para lo sensible | `settings.php` lee con `getenv()` la base de datos, el `hash_salt` y los *trusted hosts*. Los valores vienen del `.env`, que no se sube. | Una misma imagen sirve para cualquier entorno, y la imagen pública de DockerHub no contiene ninguna contraseña. |
| Etiquetado de versiones | `0.1.0` (módulo provisional), `1.0.0` (versión final) y `latest`. En el compose se elige la versión con `VERSION`. | Sabemos exactamente qué versión hay desplegada y podemos volver a la anterior cambiando solo la etiqueta. |

### 1.3 Construcción y publicación en DockerHub

Con el plugin de Alex ya integrado, hemos construido la versión final de la imagen con dos etiquetas: `1.0.0`, que no cambia nunca, y `latest`, que apunta siempre a la última versión.

```bash
docker build -t oriolcoll7/cc-sentiment:1.0.0 -t oriolcoll7/cc-sentiment:latest .
```

![Figura 6. Construcción de la imagen 1.0.0](capturas/ex2-11-build-final.png)
*Figura 6. Últimos pasos de la construcción de la imagen 1.0.0, con las etiquetas `1.0.0` y `latest`.*

![Figura 7. Imágenes cc-sentiment en la máquina](capturas/ex2-12-imagen-final.png)
*Figura 7. Las etiquetas `1.0.0` y `latest` apuntan a la misma imagen (mismo ID). La `0.1.0` es la versión con el módulo provisional.*

Hemos iniciado sesión en DockerHub con `docker login` y hemos subido las dos etiquetas con `docker push`. Como apuntan a la misma imagen, al subir `latest` todas las capas ya existen y no se vuelven a enviar.

```bash
docker push oriolcoll7/cc-sentiment:1.0.0
docker push oriolcoll7/cc-sentiment:latest
```

![Figura 8. Subida de la etiqueta latest a DockerHub](capturas/ex2-13-push-dockerhub-b.png)
*Figura 8. Subida de la etiqueta `latest` a DockerHub: las capas ya existían porque acababan de subirse con la `1.0.0`.*

![Figura 9. Repositorio oriolcoll7/cc-sentiment en DockerHub](capturas/ex2-14-dockerhub-web.png)
*Figura 9. Repositorio `oriolcoll7/cc-sentiment` en DockerHub con las etiquetas `latest` y `1.0.0` (mismo *digest*).*

**Repositorio en DockerHub:** https://hub.docker.com/r/oriolcoll7/cc-sentiment (etiquetas `1.0.0` y `latest`).

**Código fuente:** https://github.com/kpiax/practicaCMS (rama `docker`).

#### Reproducir el entorno de test desde cero

En cualquier máquina con Docker y Docker Compose:

1. Descargar el repositorio y entrar en la carpeta del entorno de test:
   ```bash
   git clone https://github.com/kpiax/practicaCMS.git
   cd practicaCMS/despliegue/test
   ```
2. Crear el `.env` a partir de la plantilla:
   ```bash
   cp .env.example .env
   ```
3. Editar `.env`:
   - Cambiar cada `cambiar` por un valor aleatorio. Lo generamos con `openssl rand -hex 16` (para `DRUPAL_HASH_SALT`, `openssl rand -hex 32`).
   - Poner `VERSION=1.0.0`.
   - Añadir la IP o el dominio de la máquina en `DRUPAL_TRUSTED_HOSTS`.
4. Arrancar el entorno:
   ```bash
   docker compose up -d
   ```
   Compose descarga de DockerHub la imagen `oriolcoll7/cc-sentiment:1.0.0`. La primera vez, Drupal se instala solo y `ollama-init` descarga el modelo (unos 500 MB).
5. Abrir `http://<ip-de-la-máquina>/` y entrar como `admin` con la contraseña de `DRUPAL_ADMIN_PASSWORD`.

No hace falta construir la imagen ni tener el código del módulo: todo va dentro de la imagen publicada.

### 1.4 Entorno de test en ISARD

Hemos montado el entorno de test en nuestra máquina de ISARD con Docker Compose. Usa la imagen propia y añade un proxy inverso Nginx, que es el único punto de entrada desde fuera. Los ficheros están en `despliegue/test/`:

| Fichero | Para qué sirve |
|---|---|
| `docker-compose.yml` | Define los cinco servicios del entorno. |
| `nginx/default.conf` | Configuración del proxy inverso. |
| `.env.example` | Plantilla de variables. El `.env` real (con las contraseñas) solo está en la máquina y no se sube. |

#### `docker-compose.yml`, servicio por servicio

```yaml
name: cc-test
```
Nombre del proyecto. Todos los contenedores, volúmenes y redes empiezan por `cc-test`, así no se mezclan con el entorno de desarrollo (`cc-…`) ni con otros proyectos de la máquina.

**`proxy`**
```yaml
  proxy:
    image: nginx:1.30-alpine
    restart: unless-stopped
    ports:
      - "${PROXY_PORT:-80}:80"
    volumes:
      - ./nginx/default.conf:/etc/nginx/conf.d/default.conf:ro
    depends_on:
      drupal:
        condition: service_healthy
```
Nginx oficial, versión estable 1.30 sobre Alpine, una imagen muy pequeña. Es el **único servicio que publica un puerto**: el 80 de la máquina. Montamos nuestra configuración en modo solo lectura (`:ro`). Solo arranca cuando Drupal está sano, para no devolver errores 502 mientras Drupal se instala.

**`drupal`**
```yaml
  drupal:
    image: ${IMAGEN:-oriolcoll7/cc-sentiment}:${VERSION:-0.1.0}
    restart: unless-stopped
    environment:
      DB_HOST: db
      DB_NAME: ${MARIADB_DATABASE:?Falta el fichero .env}
      ...
      DRUPAL_REVERSE_PROXY: "1"
      OLLAMA_API_URL: http://ollama:11434/api/generate
      OLLAMA_MODEL: ${OLLAMA_MODEL:-qwen3:0.6b}
    volumes:
      - drupal_files:/opt/drupal/web/sites/default/files
    depends_on: (db y ollama sanos)
    healthcheck:
      test: ["CMD", "curl", "-fsS", "-o", "/dev/null", "-H", "Host: localhost", "http://127.0.0.1:8080/user/login"]
      start_period: 180s
```
Nuestra imagen. La imagen y la versión salen de `.env`, así que para pasar a la 1.0.0 solo cambiamos `VERSION`. **No publica ningún puerto**: solo se llega a ella a través del proxy. Todas las variables sensibles vienen de `.env`. La sintaxis `${VAR:?…}` hace que Compose se pare con un mensaje si falta alguna. `DRUPAL_REVERSE_PROXY` hace que Drupal acepte las cabeceras del proxy. `OLLAMA_API_URL` usa el nombre del servicio `ollama`, que Docker resuelve en la red interna. El volumen `drupal_files` guarda los ficheros subidos aunque se recree el contenedor. El *healthcheck* pide la página de acceso de Drupal. Le damos 3 minutos de margen (`start_period`) porque la primera vez se instala Drupal.

**`db`**
```yaml
  db:
    image: mariadb:11.8
    environment: (base de datos, usuario y contraseñas desde .env)
    volumes:
      - db_data:/var/lib/mysql
    healthcheck:
      test: ["CMD", "healthcheck.sh", "--connect", "--innodb_initialized"]
```
MariaDB oficial, rama 11.8, que es una versión de soporte largo (LTS). Fijamos la versión para que una actualización no cambie la base de datos sin que lo decidamos. Los datos van en el volumen `db_data`. El *healthcheck* usa el script que trae la propia imagen y solo da la base de datos por lista cuando acepta conexiones.

**`ollama`**
```yaml
  ollama:
    image: ollama/ollama:0.40.19
    volumes:
      - ollama_data:/root/.ollama
    healthcheck:
      test: ["CMD", "ollama", "list"]
```
Servidor de IA local, con una versión fija. No publica ningún puerto: solo Drupal lo usa, por la red interna. Los modelos se guardan en `ollama_data`, así no se vuelven a descargar en cada arranque.

**`ollama-init`**
```yaml
  ollama-init:
    image: ollama/ollama:0.40.19
    environment:
      OLLAMA_HOST: ollama:11434
    entrypoint: ["ollama", "pull", "${OLLAMA_MODEL:-qwen3:0.6b}"]
    restart: "no"
```
Contenedor de un solo uso. Cuando `ollama` está listo, le pide que descargue el modelo `qwen3:0.6b` y termina. Si el modelo ya está en el volumen, acaba en pocos segundos.

```yaml
volumes:
  drupal_files:
  db_data:
  ollama_data:
```
Los tres volúmenes con nombre que conservan los datos entre reinicios.

#### `nginx/default.conf`

```nginx
location / {
    proxy_pass http://drupal:8080;
    proxy_set_header Host $host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_read_timeout 300s;
}
```
Nginx reenvía todas las peticiones al puerto 8080 del contenedor `drupal`:
- Pasa el `Host` original, para que Drupal compruebe sus *trusted hosts*.
- Pasa la IP real del visitante (`X-Real-IP` y `X-Forwarded-For`), para que en Drupal no aparezca siempre la IP del proxy.
- Pasa el protocolo original (`X-Forwarded-Proto`).
- Sube el tiempo de espera a 300 segundos, porque al comentar un artículo Drupal espera la respuesta de Ollama, que puede tardar.
- Con `client_max_body_size 32m` se pueden subir ficheros de hasta 32 MB.

#### `.env.example`

Tiene todas las variables con valores de ejemplo. El `.env` real lo hemos creado en la máquina a partir de esta plantilla, con contraseñas y `hash_salt` aleatorios (`openssl rand -hex`) y permisos 600. `.gitignore` lo excluye. `DRUPAL_TRUSTED_HOSTS` lleva los nombres con los que se puede entrar en la web: `localhost` y la IP de la máquina de ISARD (192.168.120.98). Va entre comillas simples para que Compose no interprete los `$` de las expresiones regulares.

#### Despliegue

Desde `despliegue/test/`:

```bash
docker compose up -d
```

El orden de arranque lo controlan los `depends_on` con `service_healthy`: primero `db` y `ollama`, después `drupal` (que instala Drupal y activa el módulo) y al final `proxy`.

![Figura 10. Servicios del entorno de test en marcha](capturas/ex2-06-compose-up.png)
*Figura 10. Servicios del entorno de test en marcha. Solo el proxy publica un puerto (0.0.0.0:80). Los puertos de `drupal`, `db` y `ollama` solo se ven dentro de la red de Docker.*

En la figura 6, `drupal` muestra `80/tcp, 8080/tcp`. El 80 viene declarado en la imagen base, pero Apache ya no escucha en él, y ninguno de los dos está publicado.

![Figura 11. Modelo qwen3:0.6b descargado en Ollama](capturas/ex2-07-modelo-descargado.png)
*Figura 11. Modelo qwen3:0.6b descargado en Ollama por `ollama-init`.*

![Figura 12. Módulo cc_sentiment activado](capturas/ex2-08-modulo-activado.png)
*Figura 12. El módulo cc_sentiment aparece activado (Enabled) en el Drupal del entorno de test.*

En la web de administración (Ampliar, `/admin/modules`) el módulo también aparece activado, dentro de su paquete «Coll & Capitán».

![Figura 13. Módulo cc_sentiment activado en la administración de Drupal](capturas/ex2-10-modulo-activado-web-b.png)
*Figura 13. Módulo CC Sentiment activado en la página de módulos de Drupal, dentro del paquete «Coll & Capitán».*

![Figura 14. Drupal a través del proxy Nginx](capturas/ex2-09-drupal-por-proxy.png)
*Figura 14. Drupal servido a través del proxy Nginx en la IP de la máquina de ISARD (http://192.168.120.98/).*

#### Redespliegue con la imagen 1.0.0

Para pasar a la versión final hemos puesto `VERSION=1.0.0` en `.env` (y como valor por defecto en el compose). La primera instalación del entorno de test se había hecho en inglés con la 0.1.0, así que lo hemos reinstalado desde cero: paramos el entorno con `docker compose down` y borramos solo los volúmenes `db_data` y `drupal_files`, para no tener que volver a descargar el modelo de IA. Después:

```bash
docker compose up -d
```

![Figura 15. Arranque de la imagen 1.0.0 en el entorno de test](capturas/ex2-20-redespliegue-b.png)
*Figura 15. Mensajes del `entrypoint` en el primer arranque de la 1.0.0: instala Drupal, crea el tipo «Article», activa el módulo y configura los comentarios.*

Al final hemos vuelto a crear los dos artículos de prueba en catalán (node/1, sobre accidentes de tráfico, y node/2, sobre contratos de alquiler).

### 1.5 Pruebas funcionales

Las hemos hecho en el entorno de test (http://192.168.120.98/), con la imagen 1.0.0 descargada de DockerHub.

| N.º | Prueba | Pasos | Resultado esperado | Resultado obtenido | Captura |
|---|---|---|---|---|---|
| P1 | Un usuario comenta un artículo | En node/1, «Afegeix un nou comentari», escribir una queja y pulsar «Desa». | El comentario se guarda y se publica. | Correcto: el comentario aparece en el artículo. | Figura 16 |
| P2 | El texto, el sentimiento y la respuesta quedan en `cc_sentiment_log` | Consultar la tabla desde el contenedor `db`. | Una fila con el texto, un sentimiento de la lista, la respuesta y el estado `ok`. | Correcto: sentimiento `malestar`, respuesta adaptada y estado `ok`. | Figura 17 |
| P3 | La respuesta automática se ve en el frontal | Volver al artículo. | Debajo del comentario, una «Resposta automàtica» de `assistent_cc`. | Correcto: la respuesta sale como respuesta al comentario, en unos segundos. | Figura 18 |
| P4 | Un cambio en el panel se aplica sin tocar el código | En el panel del módulo, cambiar la respuesta modelo de `alegria` y guardar. Después, comentar node/2 con un agradecimiento. | La nueva respuesta usa el texto cambiado. | Correcto: sentimiento `alegria` y la respuesta empieza con la frase nueva. | Figuras 19 y 20 |

![Figura 16. P1: formulario de comentario con la queja de un cliente](capturas/ex2-15-p1-comentario-c.png)
*Figura 16. P1: formulario de comentario de node/1 con la queja de un cliente, antes de pulsar «Desa».*

![Figura 17. P2: registro en la tabla cc_sentiment_log](capturas/ex2-16-p2-tabla.png)
*Figura 17. P2: el comentario queda en `cc_sentiment_log` con el sentimiento `malestar`, la respuesta generada y el estado `ok`.*

![Figura 18. P3: respuesta automática en el frontal](capturas/ex2-17-p3-respuesta.png)
*Figura 18. P3: la «Resposta automàtica» de `assistent_cc` aparece como respuesta al comentario.*

![Figura 19. P4: panel con la respuesta modelo de alegria cambiada](capturas/ex2-18-p4-config.png)
*Figura 19. P4: panel del módulo con la respuesta modelo de `alegria` cambiada por «Moltes gràcies pel vostre comentari. Equip Coll & Capitán.».*

![Figura 20. P4: respuesta generada con la configuración nueva](capturas/ex2-19-p4-efecto.png)
*Figura 20. P4: la respuesta al agradecimiento de node/2 ya empieza con la frase nueva del panel.*

En P4, el modelo ha tomado la primera frase del texto nuevo, pero ha terminado con una frase de otra respuesta modelo. Es una limitación de un modelo tan pequeño (`qwen3:0.6b`): sigue el panel, pero no siempre al pie de la letra. Después de la prueba hemos restaurado el valor por defecto del prompt.

### 1.6 Problemas encontrados y soluciones

| Problema | Causa | Solución |
|---|---|---|
| La construcción falla con «the --chmod option requires BuildKit». | El Docker de ISARD usa el constructor clásico, que no acepta `COPY --chmod`. | Quitamos `--chmod` y guardamos los permisos en el repositorio (`entrypoint.sh` con 755), porque `COPY` los conserva. |
| Las capturas cortan las líneas largas del Dockerfile. | La pantalla de la máquina mide solo 960 px de ancho. | Añadimos la opción `CAPTURA_FUENTE` a `herramientas/captura.sh` y repetimos las capturas con letra 9 (sufijo `-b`). |
| Aviso AH00558 de Apache en los logs. | Apache no tenía `ServerName`. | Lo fijamos en el `RUN` del Dockerfile. |
| Compose podía interpretar los `$` de `DRUPAL_TRUSTED_HOSTS` como variables. | En `.env`, Compose sustituye las variables de los valores que no van entre comillas. | Ponemos el valor entre comillas simples, que Compose lee de forma literal. |
| No podíamos entrar como `admin` en el Drupal de test. | La contraseña es aleatoria y está solo en `.env`, así que la escribimos mal. | Entramos con un enlace de un solo uso (`drush user:login`) y cambiamos la contraseña desde la web. |
| Los artículos de prueba daban error 500 y no se podía comentar. | En Drupal 11.4 el perfil `standard` ya no crea ningún tipo de contenido: no existían ni «Article» ni los comentarios. | Hemos aplicado la *recipe* `core/recipes/article_comment` en el entorno de test y la hemos añadido al `entrypoint.sh`, para que cada instalación nueva de la imagen la aplique sola. Lo hemos comprobado con una instalación desde cero. |
| Con la imagen 1.0.0, el Drupal de test no podía ejecutar el script de comentarios de Alex. | Lo habíamos instalado en inglés, y el script necesita el idioma catalán (traduce textos del frontal). | Añadimos `--locale=ca` a la instalación del `entrypoint`. Lo probamos primero en un entorno temporal desde cero y después reinstalamos el entorno de test: solo borramos los volúmenes de la base de datos y de los ficheros, y mantuvimos el del modelo de IA. |
| En las capturas web de las pruebas no se veía el formulario. | En el escritorio de ISARD (Wayland) el script no puede poner Firefox delante: la terminal tapaba la página, o la página se abría por arriba. | Damos 30 segundos de espera para poner Firefox delante a mano y usamos URL con ancla (`#comment-1`, `#edit-prompt-response`). Las capturas que salieron mal se repitieron con los sufijos `-b` y `-c`. |
| En la página de módulos no se veía `cc_sentiment`. | La página es muy larga y empieza por el bloque «Core». | Repetimos la captura con un ancla (`#edit-modules-coll-capitn`) que abre la página en el paquete del módulo. |

---

## 2. Ejercicio 4 · Arquitectura de despliegue para la memoria

### 2.1 Entorno de test (Docker Compose en ISARD)

```mermaid
flowchart LR
    U[Navegador] -->|HTTP :80| P[proxy<br/>nginx:1.30-alpine]
    subgraph Red interna de Docker cc-test
        P -->|:8080| D[drupal<br/>oriolcoll7/cc-sentiment]
        D -->|:3306| DB[(db<br/>mariadb:11.8)]
        D -->|:11434 /api/generate| O[ollama<br/>qwen3:0.6b]
        I[ollama-init] -.->|ollama pull| O
    end
    D --- V1[(drupal_files)]
    DB --- V2[(db_data)]
    O --- V3[(ollama_data)]
```

Flujo de una petición cuando un cliente comenta un artículo:

1. El navegador envía el comentario al puerto 80 de la máquina de ISARD. Ahí solo escucha el proxy Nginx.
2. Nginx reenvía la petición a `drupal:8080`, con la IP real del cliente en las cabeceras.
3. Drupal guarda el comentario en MariaDB (`db`).
4. El módulo `cc_sentiment` envía el texto a Ollama (`http://ollama:11434/api/generate`) para saber su sentimiento y pide una respuesta adaptada a ese sentimiento.
5. Drupal publica la respuesta como comentario del usuario `assistent_cc` y guarda el registro en `cc_sentiment_log`.
6. La página vuelve al navegador por el mismo camino: Drupal, después Nginx y al final el cliente.

Solo el proxy está expuesto. La base de datos y Ollama no son accesibles desde fuera de la máquina.

### 2.2 Buenas prácticas aplicadas al Dockerfile

Las seis buenas prácticas están en la tabla del apartado 1.2. En resumen: imagen base oficial con la versión fija, una sola capa con las cachés limpias, `.dockerignore`, usuario `www-data` en el puerto 8080, secretos en variables de entorno y versiones etiquetadas.

---

## 3. Planificación · Tareas de la parte 2

Tareas de la Parte 2 hechas por Oriol (SysAdmin & DevOps), para pasarlas al Gantt y a la herramienta de seguimiento:

| N.º | Tarea | Inicio | Fin | Horas estimadas | Responsable | Estado |
|---|---|---|---|---|---|---|
| 1 | Requisitos de la máquina de ISARD | 2026-12-02 | 2026-12-02 | 0,5 | Oriol | Hecha |
| 2 | Dockerfile, `settings.php`, `entrypoint.sh` y `.dockerignore` | 2026-12-02 | 2026-12-02 | 4 | Oriol | Hecha |
| 3 | Construcción y pruebas de la imagen 0.1.0 | 2026-12-02 | 2026-12-02 | 1,5 | Oriol | Hecha |
| 4 | Documentación del Dockerfile | 2026-12-02 | 2026-12-02 | 2 | Oriol | Hecha |
| 5 | Compose de test, proxy Nginx y `.env.example` | 2026-12-02 | 2026-12-02 | 3 | Oriol | Hecha |
| 6 | Despliegue del entorno de test en ISARD | 2026-12-02 | 2026-12-02 | 1 | Oriol | Hecha |
| 7 | Documentación del compose de test | 2026-12-02 | 2026-12-02 | 1,5 | Oriol | Hecha |
| 8 | Buenas prácticas y arquitectura de despliegue | 2026-12-02 | 2026-12-02 | 1,5 | Oriol | Hecha |
| 9 | Integración del plugin de Alex en la imagen | 2026-12-03 | 2026-12-03 | 1,5 | Oriol | Hecha |
| 10 | Imagen 1.0.0 y publicación en DockerHub | 2026-12-03 | 2026-12-03 | 1 | Oriol | Hecha |
| 11 | Redespliegue del entorno de test con la 1.0.0 | 2026-12-03 | 2026-12-03 | 0,5 | Oriol | Hecha |
| 12 | Pruebas funcionales P1–P4 | 2026-12-03 | 2026-12-03 | 2 | Oriol | Hecha |
| 13 | Guion y grabación de la reunión con el cliente | 2026-12-02 | — | 2 | Oriol y Alex | Guion hecho; falta grabar |
| 14 | Preparación de la defensa | 2026-12-02 | 2026-12-03 | 1,5 | Oriol | Hecha |
| 15 | Revisión final y merge a `main` | 2026-12-03 | — | 1 | Oriol | Revisión hecha; merge pendiente |
| | **Total** | | | **24,5** | | |

Dependencia principal: las tareas 9 a 12 no podían empezar hasta que Alex marcase el plugin como «listo para integrar» (2026-12-02; versión simplificada el 2026-12-03).

## 4. Guion de la reunión con el cliente (mi parte)

Reunión en Google Meet con el cliente (Coll & Capitán Advocats). Mi parte dura **5 minutos como máximo**, compartiendo mi pantalla. Antes de empezar, conviene tener abiertas estas pestañas y terminales:
- terminal en `despliegue/test/`, con el entorno en marcha;
- navegador con el Drupal de test (`http://192.168.120.98/`), con la sesión de admin iniciada;
- navegador con el repositorio de DockerHub;
- un artículo del blog con algún comentario ya respondido (node/1), por si Ollama tarda;
- el texto del comentario de la demo preparado para pegarlo, por ejemplo: «Moltes gràcies per l'article, m'ha aclarit molts dubtes sobre el lloguer.».

| Tiempo | Qué digo | Qué enseño en pantalla |
|---|---|---|
| 0:00–0:30 | «Ahora os explico cómo hemos empaquetado el producto y cómo está desplegado. Alex os ha enseñado qué hace el módulo; yo os enseño dónde vive.» | — |
| 0:30–1:30 | «Todo el producto (Drupal, el módulo y sus dependencias) está en una imagen Docker propia, publicada en DockerHub. Cualquier servidor con Docker puede descargarla, y el módulo ya viene instalado y activado. No hay contraseñas dentro: se configuran en cada servidor.» | Página de DockerHub con las etiquetas `1.0.0` y `latest`. |
| 1:30–2:45 | «El entorno de test tiene cuatro piezas: un proxy, que es la única puerta de entrada; Drupal con el módulo; la base de datos; y Ollama, la IA, que funciona dentro de vuestro servidor. Los comentarios de vuestros clientes no salen nunca a un servicio externo.» | Diagrama del apartado 2.1 y `docker compose ps`. |
| 2:45–4:15 | «Os lo enseño funcionando: un cliente comenta un artículo… y en unos segundos aparece la respuesta automática, firmada por el asistente del despacho. En la base de datos queda registrado el comentario, el sentimiento detectado y la respuesta.» | Prueba P1 + P3 en directo en node/2 y consulta de `cc_sentiment_log` (P2) con el comando de la Figura 17. |
| 4:15–4:45 | «Si queréis cambiar el tono de las respuestas o el modelo de IA, se hace desde este panel, sin tocar código.» | Panel de configuración del módulo (P4). |
| 4:45–5:00 | «Con esto, el producto está listo para pasar a producción. ¿Tenéis alguna pregunta?» | — |

Preguntas que puede hacer el cliente y respuestas cortas:
- **¿Qué pasa si se cae la IA?** El comentario se publica igualmente; solo falta la respuesta automática. Queda apuntado como `error` en el registro, para poder revisarlo.
- **¿Dónde están nuestros datos?** En la base de datos del servidor, dentro de un volumen de Docker. No salen a ningún servicio externo.
- **¿Cómo se actualiza?** Publicamos una nueva versión de la imagen y en el servidor solo hay que cambiar `VERSION` en `.env` y ejecutar `docker compose up -d`. Los datos se conservan.

## 5. Preparación de la defensa

**Imagen Docker**

1. **¿Por qué `drupal:11-apache` y no `latest` o `fpm`?** Con `11-apache` recibimos los parches de Drupal 11 sin arriesgarnos a pasar a Drupal 12 de golpe. Con `latest` no sabríamos qué versión tenemos. `fpm` necesitaría otro contenedor con un servidor web; Apache trae servidor y PHP juntos.
2. **¿Por qué el puerto 8080?** El contenedor se ejecuta con `www-data`, que no es root, y un usuario sin privilegios no puede abrir puertos por debajo del 1024.
3. **¿Por qué un solo `RUN` y limpiar las cachés en él?** Cada instrucción crea una capa. Si borramos las cachés en otra capa, siguen ocupando espacio en la anterior. Con una sola capa la imagen solo crece 13 MB respecto a la base.
4. **¿Por qué el módulo se copia al final?** Es lo que más cambia. Docker reutiliza la caché de las capas anteriores, así que una nueva versión del módulo se construye en segundos.
5. **¿Dónde están las contraseñas?** En el `.env` de cada servidor, que no se sube a git. `settings.php` las lee con `getenv()`. La imagen de DockerHub no contiene ninguna.
6. **¿Qué pasa si reinicio el contenedor? ¿Se reinstala Drupal?** No. El `entrypoint` cuenta las tablas de la base de datos y solo instala si está vacía. Si ya hay tablas, solo activa el módulo y arranca Apache.
7. **¿Para qué sirve el `.dockerignore`?** Para no enviar a Docker lo que no hace falta (git, documentación, compose) y, sobre todo, para que un `.env` con contraseñas nunca entre en la imagen.
8. **¿Para qué se usa `exec` al final del `entrypoint`?** Para que Apache sustituya al script y sea el proceso principal del contenedor. Así recibe la señal de parada de `docker stop` y se cierra bien.

**Entorno de test**

9. **¿Para qué sirve el proxy Nginx si Drupal ya tiene Apache?** Es la única puerta de entrada: Drupal, MariaDB y Ollama no publican puertos. Además, permitiría añadir HTTPS o balancear varias instancias sin tocar Drupal.
10. **¿Cómo se comunican los contenedores?** Por la red interna que crea Compose. Cada servicio se llama por su nombre (`db`, `ollama`, `drupal`), que Docker resuelve como un DNS.
11. **¿Cómo os aseguráis del orden de arranque?** Con `depends_on` y `condition: service_healthy`. Drupal espera a que `db` y `ollama` pasen su *healthcheck*, y el proxy espera a Drupal.
12. **¿Qué datos se pierden si borro los contenedores?** Ninguno. La base de datos, los ficheros subidos y el modelo de IA están en volúmenes con nombre. Solo se perderían con `docker compose down -v`.
13. **¿Por qué `qwen3:0.6b`?** Es un modelo muy pequeño (522 MB) que funciona sin tarjeta gráfica en las máquinas de ISARD y responde en pocos segundos. Para clasificar el sentimiento y escribir una respuesta corta es suficiente.

**Plugin**

14. **¿Cómo se evita que el módulo responda a sus propias respuestas (bucle)?** En `hook_comment_insert`, si el autor del comentario es `assistent_cc`, el módulo no hace nada.
15. **¿Qué pasa si Ollama no responde?** El comentario del cliente se queda publicado igualmente. El módulo espera como máximo 90 segundos, marca el registro de `cc_sentiment_log` con el estado `error` y lo apunta en el registro de Drupal. Por eso el `proxy_read_timeout` de Nginx es de 300 s, más que el tiempo de espera del módulo.
16. **¿Cómo os aseguráis de que la IA devuelve un sentimiento válido?** El módulo pide a Ollama una salida en JSON con la lista de sentimientos como únicos valores posibles (campo `format`), con temperatura 0. Si aun así llega una etiqueta desconocida, usa `neutralitat`.
17. **¿Qué hace el script `configurar_comentarios.php` y por qué no está en el módulo?** Son ajustes del sitio, no del módulo: comentarios sin editor, formulario en una página propia, textos en catalán y permisos. El `entrypoint` lo ejecuta en cada arranque, y como se puede repetir sin problema, no estropea nada.
