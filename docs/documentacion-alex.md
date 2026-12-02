# Documentación técnica · Módulo de análisis de sentimiento

**Práctica:** AP04 · Evolutivo y despliegue del CMS (parte 2)
**Proyecto:** Coll & Capitán Advocats · Drupal
**Autor:** <RELLENAR: nombre y apellidos> · **Grupo:** <RELLENAR> · **Fecha:** <RELLENAR>
**Rol:** CMS Developer & QA · Project Manager

---

## 1. Ejercicio 1 · Programación del plugin de análisis de sentimiento

### 1.1 Entorno de desarrollo

#### Requisitos de la máquina

Hemos comprobado que la máquina de ISARD tiene `docker` (con Compose v5), `git`, `xterm`, `import` (ImageMagick) y `xdotool`, y que hay entorno gráfico (`DISPLAY=:0`). No ha hecho falta instalar nada.

#### Compose de desarrollo

Usamos el fichero `docker-compose.yml` de la raíz del repositorio. Coincide con el contrato del proyecto. Estos son sus servicios:

- **`drupal`**: imagen oficial `drupal:11-apache`, publicada en el puerto 8080. Monta `./modules/custom` en `/opt/drupal/web/modules/custom`, de modo que el código del módulo que editamos en el repositorio aparece al momento dentro del contenedor. La carpeta `sites` va en un volumen para no perder `settings.php` ni los ficheros subidos. Espera a que `db` y `ollama` estén sanos antes de arrancar.
- **`db`**: MariaDB 11. Lee el nombre de la base de datos, el usuario y las contraseñas del fichero `.env`, y guarda los datos en el volumen `db_data`. Tiene un *healthcheck* que comprueba que InnoDB está listo.
- **`ollama`**: servidor de IA local. Guarda los modelos en el volumen `ollama_data` para no descargarlos cada vez. No publica puertos: solo lo usa Drupal por la red interna, con el nombre `ollama`.
- **`ollama-init`**: contenedor de un solo uso que se conecta a `ollama` y descarga el modelo (`qwen3:0.6b` por defecto). Termina cuando acaba la descarga.

#### Levantar el entorno

El puerto 8080 estaba ocupado por el contenedor `drupal-dev-drupal-1` (Drupal 10 de la práctica AC03). Lo hemos parado con `docker stop drupal-dev-drupal-1` y hemos evitado que vuelva a arrancar al reiniciar la VM con `docker update --restart=no drupal-dev-drupal-1`. No lo hemos borrado, así que sus datos se conservan.

Después hemos creado el fichero `.env` a partir de `.env.example`, con contraseñas aleatorias generadas con `openssl rand -hex 16`, y hemos levantado el entorno con `docker compose up -d`.

![Figura 1. Contenedores del entorno de desarrollo en marcha](capturas/ex1-01-contenedores-desarrollo.png)
*Figura 1. Contenedores del entorno de desarrollo en marcha.*

#### Modelo de IA

El servicio `ollama-init` ha descargado el modelo `qwen3:0.6b` (522 MB) al levantar el entorno. Lo hemos comprobado con `ollama list`.

![Figura 2. Modelo qwen3:0.6b disponible en Ollama](capturas/ex1-02-modelo-ollama.png)
*Figura 2. Modelo qwen3:0.6b disponible en Ollama.*

#### Conectividad entre Drupal y Ollama

Desde el contenedor `drupal` hemos llamado a `http://ollama:11434/api/tags` (lista de modelos) y a `/api/generate` con `"stream": false` y `"think": false`. La segunda prueba devuelve una respuesta del modelo, así que Drupal llega a Ollama por la red interna de Docker usando el nombre del servicio.

![Figura 3. Prueba de /api/generate desde el contenedor de Drupal](capturas/ex1-03-conexion-drupal-ollama.png)
*Figura 3. Prueba de /api/generate desde el contenedor de Drupal.*

#### Drupal instalado y Drush

La imagen oficial no incluye Drush. Lo hemos instalado dentro del contenedor con `composer require drush/drush` (Drush 13.8). En desarrollo este cambio se pierde si se recrea el contenedor; en la imagen propia del Ejercicio 2 Drush tiene que venir instalado.

Después hemos instalado Drupal 11.4 con `drush site:install standard --locale=ca`, usando los datos de la base de datos del fichero `.env`. La contraseña del administrador se ha generado al azar y no se guarda en el repositorio.

#### Datos de prueba

- Usuario `client_prova` con el rol *authenticated*.
- Permisos del rol *authenticated*: `access comments`, `post comments` y `skip comment approval` (los usuarios registrados comentan sin aprobación). Los anónimos pueden ver los comentarios.
- Artículo de ejemplo: «Què fer si reps una carta de reclamació de deute» (`/node/2`).
- Los comentarios de `article` están activados y en modo de hilos (`default_mode: 1`).

#### Problemas encontrados

- **Puerto 8080 ocupado** por el Drupal de la AC03. Solución: `docker stop` y `docker update --restart=no`, sin borrar el contenedor.
- **El perfil `standard` de Drupal 11.4 ya no crea el tipo `article` ni activa el módulo `comment`.** En esta versión esas piezas se han pasado a *recipes* de core. Lo hemos visto al intentar configurar los comentarios del artículo («Bundle 'article' does not exist»). Solución: aplicar la recipe de core `article_comment` con `drush recipe core/recipes/article_comment`, que crea el tipo `article`, activa `comment` y añade el campo de comentarios al artículo. También hemos borrado un nodo de prueba que se había guardado con un tipo inexistente antes de aplicar la recipe.

### 1.2 Elemento capturado y justificación
<!-- PENDIENTE: D1 -->

### 1.3 Tarea 1 · Captura y persistencia del texto
<!-- PENDIENTE: B1, B4, B5 -->

### 1.4 Tarea 2 · Panel de configuración
<!-- PENDIENTE: B2, B3 -->

### 1.5 Tarea 3 · Análisis de sentimiento con IA
<!-- PENDIENTE: C1, C2 -->

### 1.6 Tarea 4 · Generación y publicación de la respuesta automática
<!-- PENDIENTE: C3, C4 -->

### 1.7 Pruebas realizadas
<!-- PENDIENTE: C5 -->

### 1.8 Problemas encontrados y soluciones
<!-- PENDIENTE: resumen de los problemas reales de todo el ejercicio -->

---

## 2. Ejercicio 4 · Documentación del plugin para la memoria

### 2.1 Descripción funcional
<!-- PENDIENTE: D2 -->

### 2.2 Documentación técnica
<!-- PENDIENTE: D2 (ficheros, servicios, tabla, diagrama de flujo) -->

### 2.3 Guía de instalación y uso
<!-- PENDIENTE: D2 -->

### 2.4 Anexo · Código fuente comentado

#### 2.4.1 Lectura de los parámetros de configuración
<!-- PENDIENTE: D2 -->

#### 2.4.2 Captura del texto
<!-- PENDIENTE: D2 -->

#### 2.4.3 Envío a la API de IA y tratamiento de la respuesta
<!-- PENDIENTE: D2 -->

---

## 3. Planificación · Tareas de la parte 2
<!-- PENDIENTE: D5 -->

## 4. Guion del vídeo de demostración
<!-- PENDIENTE: D3 -->

## 5. Preparación de la defensa
<!-- PENDIENTE: D7 -->

## 6. Guion de la reunión con el cliente (mi parte)
<!-- PENDIENTE: D6 -->
