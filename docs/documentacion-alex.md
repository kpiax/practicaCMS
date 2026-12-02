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

#### Estructura del módulo

Hemos creado el módulo `cc_sentiment` en `modules/custom/cc_sentiment/`, para Drupal 10 y 11 y sin módulos contrib. Depende de `node` y `comment`. Los hooks están en ficheros procedimentales y la lógica en dos servicios con inyección de dependencias (`OllamaClient` y `SentimentProcessor`). Además de los ficheros previstos, hemos añadido `OllamaException.php`, una excepción propia para los errores de comunicación con Ollama.

![Figura 4. Estructura de ficheros del módulo cc_sentiment](capturas/ex1-04-estructura-modulo.png)
*Figura 4. Estructura de ficheros del módulo cc_sentiment.*

#### Tabla propia e instalación

En `cc_sentiment.install`, `hook_schema()` define la tabla `cc_sentiment_log`: id del comentario, del artículo y del autor, el texto capturado (máximo 500 caracteres), el sentimiento, la respuesta, el estado (`pendent`, `ok` o `error`) y las fechas de creación y modificación. Drupal la crea al activar el módulo y la borra al desinstalarlo.

`hook_install()` crea el usuario `assistent_cc`, que firma las respuestas, con una contraseña aleatoria, y guarda su uid en el State API (`cc_sentiment.bot_uid`). `hook_uninstall()` borra ese usuario y la entrada del State.

Hemos activado el módulo con `drush en cc_sentiment -y` y hemos vaciado la caché con `drush cr`.

![Figura 5. Módulo cc_sentiment activado](capturas/ex1-05-modulo-activado.png)
*Figura 5. Módulo cc_sentiment activado.*

![Figura 6. Estructura de la tabla cc_sentiment_log](capturas/ex1-06-tabla-creada.png)
*Figura 6. Estructura de la tabla cc_sentiment_log.*

#### Captura del comentario

`hook_comment_insert()` se ejecuta justo después de guardar un comentario nuevo y pasa el comentario al servicio `cc_sentiment.processor`. El servicio:

1. ignora el comentario si lo ha escrito `assistent_cc` (así sus respuestas no se vuelven a procesar y se evita un bucle infinito);
2. ignora el comentario si no es de un nodo de tipo `article`;
3. toma el texto de `comment_body`, quita las etiquetas HTML y lo corta a 500 caracteres con `mb_substr`;
4. inserta una fila en `cc_sentiment_log` con `status = pendent`.

Para probarlo hemos creado un comentario como `client_prova` con `drush php:eval`, que también dispara el hook. El texto se ha guardado sin las etiquetas `<p>` y `<strong>`. También hemos comprobado que un comentario de `assistent_cc` no crea ninguna fila.

![Figura 7. Texto del comentario capturado en la tabla, en estado pendent](capturas/ex1-08-texto-capturado.png)
*Figura 7. Texto del comentario capturado en la tabla, en estado pendent.*

### 1.4 Tarea 2 · Panel de configuración

#### Configuración por defecto

La configuración se guarda en `cc_sentiment.settings`. Los valores iniciales están en `config/install/cc_sentiment.settings.yml` y su esquema en `config/schema/cc_sentiment.schema.yml`:

| Clave | Valor por defecto |
|---|---|
| `sentiments` | `alegria`, `malestar`, `neutralitat`, `enuig`, `sorpresa` |
| `api_url` | `http://ollama:11434/api/generate` |
| `model` | `qwen3:0.6b` |
| `prompt_sentiment` | Prompt de clasificación, con `{llista_sentiments}` y `{text_usuari}` |
| `prompt_response` | Prompt de respuesta, con `{sentiment}` y `{text_usuari}` |

Los prompts definitivos son distintos de los del planteamiento inicial: los hemos ajustado tras las pruebas (ver apartados 1.5 y 1.8).

#### Panel

El panel está en **Configuració → Serveis web → CC Sentiment** (`/admin/config/services/cc-sentiment`) y solo lo ven los usuarios con el permiso `administer site configuration`. Es un formulario `ConfigFormBase` (`src/Form/SettingsForm.php`) con las etiquetas en catalán.

- Los sentimientos se escriben uno por línea. Al guardar, se pasan a minúsculas y se quitan las líneas vacías y los duplicados.
- Validaciones: la URL de la API tiene que ser una URL `http` o `https` válida; el modelo no puede estar vacío; el prompt de análisis tiene que contener `{llista_sentiments}` y `{text_usuari}`, y el de respuesta, `{sentiment}` y `{text_usuari}`.

<!-- PENDIENTE captura web: Figura 8 · ex1-07-panel-configuracion -->

### 1.5 Tarea 3 · Análisis de sentimiento con IA

#### Cliente de Ollama

`OllamaClient` usa el cliente HTTP de Drupal (Guzzle) para hacer un `POST` a la `api_url` con este cuerpo JSON: el modelo, el prompt, `"stream": false` (una sola respuesta), `"think": false` (sin el razonamiento de qwen3) y la temperatura. El tiempo máximo de espera es de 90 s y el de conexión, de 5 s. Lee la configuración en cada llamada, así que un cambio en el panel se aplica al momento. Devuelve el campo `response` del JSON y, si aparece un bloque `<think>…</think>`, lo elimina. Los errores de red o de formato se registran en el canal de log `cc_sentiment` y se lanzan como `OllamaException`.

#### Análisis

`SentimentProcessor::analyze()` sustituye `{llista_sentiments}` (las etiquetas separadas por comas) y `{text_usuari}` en el prompt con `strtr()` y llama a Ollama. Para que el modelo pequeño responda siempre con una etiqueta válida hemos añadido dos cosas:

- **Salida estructurada:** la petición incluye el campo `format` con un esquema JSON en el que el sentimiento solo puede ser uno de los valores de la lista (`enum`). Ollama obliga al modelo a responder `{"sentiment": "<etiqueta>"}`.
- **Temperatura 0** en la clasificación, para que la misma frase dé siempre el mismo resultado.

Después, `matchSentiment()` normaliza la respuesta (minúsculas, sin espacios, comillas ni puntuación). La acepta si coincide con una etiqueta de la lista; si no, busca si contiene alguna; y si tampoco, usa `neutralitat` (o la primera etiqueta, si `neutralitat` no está en la lista). La etiqueta se guarda en la fila.

### 1.6 Tarea 4 · Generación y publicación de la respuesta automática

#### Respuesta y publicación

`generateReply()` sustituye `{sentiment}` y `{text_usuari}` en el prompt de respuesta y llama a Ollama. Limpia el texto (espacios sobrantes y comillas) y lo corta a 200 caracteres sin partir ninguna palabra. La respuesta se guarda en la fila.

`publishReply()` crea un comentario hijo del original: mismo nodo, campo y tipo de comentario, `pid` igual al comentario original (así aparece dentro del hilo), autor `assistent_cc`, asunto «Resposta automàtica», cuerpo en formato `plain_text` y el mismo estado de publicación que el comentario del cliente. Al final, la fila pasa a `status = ok`.

#### Errores

Todo el proceso posterior al guardado del texto está dentro de un `try/catch`. Si falla la IA (Ollama parado, URL incorrecta, respuesta vacía o con un formato inesperado), el comentario del cliente se guarda igualmente, la fila queda en `status = error` y el error se registra en el log de Drupal (canal `cc_sentiment`). El guardado del comentario nunca se rompe.

Lo hemos probado cambiando la `api_url` a un host inexistente (`http://ollama-caigut:11434/...`) con `drush config:set` y creando un comentario: el comentario se ha publicado, la fila 4 ha quedado en `error` y en el registro de Drupal aparece «Error de connexió amb Ollama… Could not resolve host». Después hemos restaurado la URL.

**Limitación:** el proceso es síncrono. El cliente espera a que Ollama responda dos veces (análisis y respuesta) antes de ver la página: en nuestras pruebas, entre 2 y 11 segundos por comentario con CPU. Con más tráfico habría que pasarlo a una cola (Queue API) que se procese con cron.

### 1.7 Pruebas realizadas

Hemos creado tres comentarios de tono distinto como `client_prova` en el artículo de ejemplo y un cuarto con Ollama inaccesible:

| cid | Comentario (resumen) | Sentimiento | Respuesta publicada | Estado |
|---|---|---|---|---|
| 21 | «Moltes gràcies per l'article! M'ha aclarit molts dubtes…» | alegria | «Moltes gràcies pel vostre comentari. Ens alegra que l'article us hagi estat útil.» | ok |
| 23 | «Estic molt molest i enfadat: fa tres setmanes que…» | enuig | «Gràcies pel comentari. Lamentem les molèsties. Escriviu-nos al despatx i us atendrem tan aviat com sigui possible.» | ok |
| 25 | «Voldria saber si el termini de prescripció és el mateix…» | neutralitat | «Moltes gràcies pel vostre comentari. Cada cas és diferent: us recomanem demanar cita al despatx perquè el puguem revisar.» | ok |
| 27 | «Prova amb Ollama sense connexió.» | — | — | error |

<!-- PENDIENTE captura web: Figura 9 · ex1-09-comentarios-prueba -->

![Figura 10. Registro completo de la tabla cc_sentiment_log](capturas/ex1-10-registro-completo-b.png)
*Figura 10. Registro completo de la tabla cc_sentiment_log.*

<!-- PENDIENTE captura web: Figura 11 · ex1-11-cambio-configuracion; Figura 12 · ex1-12-efecto-cambio -->

### 1.8 Problemas encontrados y soluciones

| Problema | Solución |
|---|---|
| El puerto 8080 estaba ocupado por el Drupal de la AC03. | `docker stop` y `docker update --restart=no` del contenedor, sin borrarlo. |
| El perfil `standard` de Drupal 11.4 no crea el tipo `article` ni activa los comentarios. | Aplicar la recipe de core `article_comment` con `drush recipe`. |
| La imagen oficial de Drupal no trae Drush. | `composer require drush/drush` dentro del contenedor (en la imagen propia tiene que venir instalado). |
| Con el prompt de análisis inicial, `qwen3:0.6b` respondía casi siempre `neutralitat` (1 acierto de 5). | Ver el detalle a continuación. |
| El prompt de respuesta inicial hacía que el modelo copiara palabras de las instrucciones («M'empàtic i oferim ajuda…») y escribiera frases sin sentido. | Cambiar la lista de tonos por instrucciones concretas y añadir tres ejemplos de respuesta. |
| El primer intento de crear el artículo con `php:eval` guardó un nodo con un tipo que todavía no existía. | Borrarlo después de aplicar la recipe y crear el artículo de nuevo. |

**Ajuste del prompt de análisis.** Hemos probado varias opciones con los mismos comentarios de tono conocido:

| Variante | Aciertos | Tiempo por clasificación |
|---|---|---|
| Prompt inicial, `think: false` | 1 de 5 | ~1 s |
| Prompt inicial, `think: true` (el modelo razona antes de responder) | 3 de 5 | 6–15 s |
| Prompt con criterios por etiqueta y ejemplos + `format` con `enum` + temperatura 0 | 5 de 7, estable | 2–3 s |

Nos hemos quedado con la última. Dos detalles han sido clave: la salida estructurada (`format`), que obliga a responder con una etiqueta de la lista, y quitar la frase «si el sentiment no és clar, respon neutralitat», que hacía que el modelo eligiera casi siempre esa etiqueta.

**Limitación conocida:** con `qwen3:0.6b`, la etiqueta `malestar` no se detecta: las quejas suaves salen como `neutralitat` y las fuertes como `enuig`. Es un límite del tamaño del modelo. Desde el panel se puede poner un modelo mayor (por ejemplo, `qwen3:1.7b`) a cambio de más tiempo de respuesta. Si se cambian las etiquetas en el panel, también hay que adaptar los criterios y ejemplos del prompt.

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
