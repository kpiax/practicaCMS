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

![Figura 1. Contenido del Dockerfile](capturas/ex2-01-dockerfile-b.png)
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
4. Activa el módulo con `drush en cc_sentiment -y`.
5. Si existen `OLLAMA_API_URL` u `OLLAMA_MODEL`, guarda su valor en `cc_sentiment.settings` con `drush cset`.
6. Vacía la caché de Drupal y arranca Apache con `exec`. Así Apache pasa a ser el proceso principal del contenedor y recibe directamente las señales de parada.

#### `.dockerignore`

![Figura 2. Contenido del .dockerignore](capturas/ex2-02-dockerignore.png)
*Figura 2. Contenido del .dockerignore.*

Excluimos todo lo que la imagen no necesita: el repositorio git, la documentación, los ficheros de estado y de roles, las herramientas de captura, los ficheros de despliegue, los compose, los temas y, sobre todo, los `.env` con contraseñas. Así el contexto de construcción es más pequeño y nunca entra en la imagen nada sensible.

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
<!-- PENDIENTE: E1 (tabla: práctica · cómo se aplica · por qué) -->

### 1.3 Construcción y publicación en DockerHub
<!-- PENDIENTE: C2, E3 (enlace y comandos para reproducir el despliegue) -->

### 1.4 Entorno de test en ISARD
<!-- PENDIENTE: B1–B4 (explicación de despliegue/test/docker-compose.yml y despliegue) -->

### 1.5 Pruebas funcionales
<!-- PENDIENTE: C4 (tabla: n.º · prueba · pasos · resultado esperado · resultado obtenido · captura) -->

### 1.6 Problemas encontrados y soluciones
<!-- PENDIENTE: resumen de los problemas reales de todo el ejercicio -->

---

## 2. Ejercicio 4 · Arquitectura de despliegue para la memoria

### 2.1 Entorno de test (Docker Compose en ISARD)
<!-- PENDIENTE: E2 (diagrama y descripción del flujo) -->

### 2.2 Buenas prácticas aplicadas al Dockerfile
<!-- PENDIENTE: remitir al apartado 1.2 o resumirlo -->

---

## 3. Planificación · Tareas de la parte 2
<!-- PENDIENTE: E4 -->

## 4. Guion de la reunión con el cliente (mi parte)
<!-- PENDIENTE: E5 -->

## 5. Preparación de la defensa
<!-- PENDIENTE: E6 -->
