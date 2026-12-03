# Documentación técnica · Módulo de análisis de sentimiento

**Práctica:** AP04 · Evolutivo y despliegue del CMS (parte 2)
**Proyecto:** Coll & Capitán Advocats · Drupal
**Autor:** Alex Capitán · **Grupo:** 2ASIXgC · **Fecha:** 03/12/2026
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

Hemos elegido capturar los **comentarios de los artículos del blog jurídico** (comentarios en nodos de tipo `article`).

- **Encaja con el negocio:** los clientes y lectores del despacho comentan los artículos para plantear dudas, agradecer la información o quejarse. Es el punto de contacto público donde una respuesta rápida y con el tono adecuado mejora la imagen y la atención del despacho.
- **Encaja con Drupal:** los comentarios son entidades del núcleo, con un hook propio (`hook_comment_insert`) que se ejecuta cuando se guarda un comentario nuevo. Además, admiten hilos, de modo que la respuesta automática se publica justo debajo del comentario al que contesta.
- **Texto adecuado para la IA:** son textos cortos y escritos por personas, en los que tiene sentido detectar una emoción. Otros elementos, como el contenido de los nodos, los escribe el propio despacho y no tiene sentido analizarlos.

### 1.3 Tarea 1 · Captura y persistencia del texto

#### Estructura del módulo

Hemos creado el módulo `cc_sentiment` en `modules/custom/cc_sentiment/`, para Drupal 10 y 11 y sin módulos contrib. Depende de `node` y `comment`. Lo hemos escrito de la forma más sencilla posible: toda la lógica está en `cc_sentiment.module`, en tres funciones, y el panel en un formulario (`src/Form/SettingsForm.php`). El resto son ficheros YAML de configuración.

![Figura 4. Estructura de ficheros del módulo cc_sentiment](capturas/ex1-04-estructura-modulo-b.png)
*Figura 4. Estructura de ficheros del módulo cc_sentiment.*

#### Tabla propia e instalación

En `cc_sentiment.install`, `hook_schema()` define la tabla `cc_sentiment_log`: id del comentario, del artículo y del autor, el texto capturado (máximo 500 caracteres), el sentimiento, la respuesta, el estado (`pendent`, `ok` o `error`) y las fechas de creación y modificación. Drupal la crea al activar el módulo y la borra al desinstalarlo.

`hook_install()` crea el usuario `assistent_cc`, que firma las respuestas, con una contraseña aleatoria. `hook_uninstall()` lo borra.

Hemos activado el módulo con `drush en cc_sentiment -y` y hemos vaciado la caché con `drush cr`.

![Figura 5. Módulo cc_sentiment activado](capturas/ex1-05-modulo-activado-b.png)
*Figura 5. Módulo cc_sentiment activado.*

![Figura 6. Estructura de la tabla cc_sentiment_log](capturas/ex1-06-tabla-creada-b.png)
*Figura 6. Estructura de la tabla cc_sentiment_log.*

#### Captura del comentario

`cc_sentiment_comment_insert()` es la implementación de `hook_comment_insert()`: Drupal la ejecuta justo después de guardar un comentario nuevo. La función:

1. ignora el comentario si no es de un nodo de tipo `article`;
2. ignora el comentario si lo ha escrito `assistent_cc` (así sus respuestas no se vuelven a procesar y se evita un bucle infinito);
3. toma el texto de `comment_body`, quita las etiquetas HTML con `strip_tags()` y lo corta a 500 caracteres con `mb_substr()`;
4. inserta una fila en `cc_sentiment_log` con `status = pendent`.

Para probarlo hemos creado comentarios como `client_prova` con `drush php:script`, que también dispara el hook. En la tabla se guarda el texto sin las etiquetas HTML.

![Figura 7. Texto de los comentarios capturado en la tabla cc_sentiment_log](capturas/ex1-08-texto-capturado-b.png)
*Figura 7. Texto de los comentarios capturado en la tabla cc_sentiment_log.*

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

Los prompts parten de los ejemplos del enunciado, adaptados al despacho y ajustados tras las pruebas (apartado 1.8). El de análisis da una frase de criterio para cada etiqueta. El de respuesta incluye una respuesta modelo para cada sentimiento y pide no empezar con «Gràcies».

#### Panel

El panel está en **Configuració → Serveis web → CC Sentiment** (`/admin/config/services/cc-sentiment`) y solo lo ven los usuarios con el permiso `administer site configuration`. Es un formulario `ConfigFormBase` (`src/Form/SettingsForm.php`) con las etiquetas en catalán.

- Los sentimientos se escriben uno por línea. Al guardar, se pasan a minúsculas y se quitan las líneas vacías.
- Validaciones: todos los campos son obligatorios y la URL tiene que ser válida (de eso se encarga Drupal); además, el prompt de análisis tiene que contener `{llista_sentiments}` y `{text_usuari}`, y el de respuesta, `{sentiment}` y `{text_usuari}`.

![Figura 8. Panel de configuración del módulo](capturas/ex1-07-panel-configuracion.png)
*Figura 8. Panel de configuración del módulo.*

### 1.5 Tarea 3 · Análisis de sentimiento con IA

#### Petición a Ollama

`cc_sentiment_ask_ollama()` usa el cliente HTTP de Drupal (`\Drupal::httpClient()`, que es Guzzle) para hacer un `POST` a la `api_url` con un cuerpo JSON: el modelo, el prompt, `"stream": false` (una sola respuesta completa), `"think": false` (sin el razonamiento de qwen3) y la temperatura. Espera como máximo 90 s. Lee la configuración en cada llamada, así que un cambio en el panel se aplica al siguiente comentario. Devuelve el campo `response` del JSON de Ollama.

#### Análisis

La función del hook sustituye `{llista_sentiments}` (las etiquetas separadas por comas) y `{text_usuari}` en el prompt con `str_replace()` y llama a Ollama. Para que el modelo pequeño responda siempre con una etiqueta válida, la petición incluye el campo `format`: un esquema JSON en el que el sentimiento solo puede ser uno de los valores de la lista (`enum`). Ollama obliga al modelo a responder `{"sentiment": "<etiqueta>"}`. En esta petición la temperatura es 0, para que la misma frase dé siempre el mismo resultado.

Después se lee el campo `sentiment` del JSON. Si no fuera una etiqueta de la lista, se guarda `neutralitat`.

### 1.6 Tarea 4 · Generación y publicación de la respuesta automática

#### Respuesta y publicación

Con el sentimiento ya detectado, se sustituyen `{sentiment}` y `{text_usuari}` en el prompt de respuesta y se llama otra vez a Ollama, ahora sin `format` (texto libre) y con temperatura 0,2. Se quitan los espacios y las comillas del principio y del final y se corta a 200 caracteres con `mb_substr()`.

`cc_sentiment_publish_reply()` crea un comentario hijo del original: mismo nodo, campo y tipo de comentario, `pid` igual al comentario original (así aparece dentro del hilo), autor `assistent_cc`, asunto «Resposta automàtica» y cuerpo en formato `plain_text`. Al final, la fila se actualiza con el sentimiento, la respuesta y `status = ok`.

#### Errores

Todo lo que va después de guardar el texto está dentro de un `try/catch`. Si falla la IA (Ollama parado, URL incorrecta o respuesta vacía), el comentario del cliente se guarda igualmente, la fila queda en `status = error` y el error se registra en el log de Drupal (tipo `cc_sentiment`).

Lo hemos probado cambiando la `api_url` a un host inexistente (`http://noexisteix:11434/...`) con `drush config:set` y creando un comentario: el comentario se ha publicado, la fila 6 ha quedado en `error` y en el registro de Drupal aparece «Error amb Ollama: cURL error 6: Could not resolve host: noexisteix». Después hemos restaurado la URL.

**Limitación:** el proceso es síncrono. El cliente espera a que Ollama responda dos veces (análisis y respuesta) antes de ver la página: en nuestras pruebas, entre 4 y 9 segundos por comentario con CPU. Con más tráfico habría que pasarlo a una cola que se procese en segundo plano (Queue API de Drupal y cron).

### 1.7 Pruebas realizadas

Hemos creado cinco comentarios de tono distinto como `client_prova` en el artículo de ejemplo y un sexto con Ollama inaccesible:

| cid | Comentario | Sentimiento | Respuesta publicada | Estado |
|---|---|---|---|---|
| 63 | «Moltes gràcies per l'article, m'ha aclarit molts dubtes sobre l'herència.» | alegria | «Ens alegra que us hagi aclarit molts dubtes. Si vols resoldre-ho, escriviu-nos al despatx.» | ok |
| 65 | «Fa tres setmanes que espero una resposta i ningú del despatx em truca. Estic molt molest i enfadat.» | enuig | «Lamentem la situació. Escriviu-nos al despatx i revisarem el vostre cas tan aviat com sigui possible.» | ok |
| 67 | «Em preocupa que el meu cas s'allargui tant, no sé què passarà.» | malestar | «Sentim que estigueu preocupat. Escriviu-nos al despatx i us ajudarem a resoldre-ho.» | ok |
| 69 | «Quin és el termini per reclamar una indemnització per un accident de trànsit?» | neutralitat | «Cada cas és diferent. Us recomanem demanar cita al despatx perquè un advocat el pugui revisar.» | ok |
| 71 | «No sabia que es podia reclamar després de tants anys, quina sorpresa!» | sorpresa | «Efectivament, molta gent no ho sap. Si voleu saber com afecta el vostre cas, demaneu cita al despatx.» | ok |
| 73 | «Prova amb Ollama sense connexió.» | — | — | error |

Las cinco etiquetas se detectan correctamente y cada respuesta tiene el tono que corresponde a su sentimiento.

![Figura 9. Comentario de prueba y respuesta automática publicada en el artículo](capturas/ex1-09-comentarios-prueba.png)
*Figura 9. Comentario de prueba y respuesta automática publicada en el artículo.*

![Figura 10. Registro completo de la tabla cc_sentiment_log](capturas/ex1-10-registro-completo-c.png)
*Figura 10. Registro completo de la tabla cc_sentiment_log.*

Para comprobar que los cambios del panel se aplican sin tocar el código, hemos cambiado en el prompt de respuesta la respuesta modelo de `alegria` por «Ens alegra molt que us hagi servit. Us esperem al proper article del blog. Equip Coll & Capitán.». El cambio lo hemos guardado con Drush, y la Figura 11 muestra el panel con el valor nuevo. Después hemos creado un comentario de agradecimiento (cid 74): la respuesta automática ya usa la frase nueva y termina con la firma del despacho (Figura 12). Al acabar, hemos restaurado el valor por defecto.

![Figura 11. Panel con la respuesta modelo de alegria cambiada](capturas/ex1-11-cambio-configuracion.png)
*Figura 11. Panel con la respuesta modelo de alegria cambiada.*

![Figura 12. Respuesta automática generada con la configuración nueva](capturas/ex1-12-efecto-cambio.png)
*Figura 12. Respuesta automática generada con la configuración nueva.*

#### Problemas con las capturas web

El escritorio de la máquina usa Wayland, y el script `captura_pantalla.sh` (que usa `import` de ImageMagick) no puede capturar la pantalla completa: la imagen no se guarda. Lo hemos resuelto pidiendo la captura al portal de escritorio de GNOME (`org.freedesktop.portal.Screenshot`), que guarda una imagen real de toda la pantalla, y abriendo la misma ventana de autoría (`usuario@hostname` y fecha) que el script.

### 1.8 Problemas encontrados y soluciones

| Problema | Solución |
|---|---|
| El puerto 8080 estaba ocupado por el Drupal de la AC03. | `docker stop` y `docker update --restart=no` del contenedor, sin borrarlo. |
| El perfil `standard` de Drupal 11.4 no crea el tipo `article` ni activa los comentarios. | Aplicar la recipe de core `article_comment` con `drush recipe`. |
| La imagen oficial de Drupal no trae Drush. | `composer require drush/drush` dentro del contenedor (en la imagen propia tiene que venir instalado). |
| El primer intento de crear el artículo con `php:eval` guardó un nodo con un tipo que todavía no existía. | Borrarlo después de aplicar la recipe y crear el artículo de nuevo. |
| Al probar desde el navegador, en el formulario de comentarios no aparecía el cuadro de texto: el campo usaba el editor CKEditor 5 (formato «HTML bàsic»), que no se mostraba en Firefox. Enviando el formulario por HTTP el comentario sí se publicaba, así que el problema era solo del editor. | Limitar el campo `comment_body` de los comentarios al formato «HTML restringit», que no lleva editor y muestra un cuadro de texto normal. Para un comentario no hace falta un editor de texto enriquecido. |
| Al pulsar «Afegeix un nou comentari», el enlace no llevaba al formulario: estaba al final del artículo, debajo de todos los comentarios, y Drupal lo carga después de la página. | Configurar el campo de comentarios de `article` para mostrar el formulario en una página propia (`form_location: false`). |
| La primera versión del módulo usaba servicios, clases propias e inyección de dependencias. Funcionaba, pero era más complicada de lo necesario y difícil de explicar. | La hemos reescrito con tres funciones en `cc_sentiment.module`. Hemos reinstalado el módulo y repetido todas las pruebas. |
| Con el prompt de análisis inicial, `qwen3:0.6b` respondía casi siempre `neutralitat`. | Ver «Ajuste del prompt de análisis». |
| Las respuestas copiaban palabras de las instrucciones o empezaban todas por «Moltes gràcies…», cosa que el enunciado pide evitar. | Ver «Ajuste del prompt de respuesta». |

**Ajuste del prompt de análisis.** Hemos probado varias opciones con comentarios de tono conocido:

| Variante | Resultado |
|---|---|
| Prompt inicial, `think: false` | 1 acierto de 5: casi todo `neutralitat`. |
| Prompt inicial, `think: true` (el modelo razona antes de responder) | 3 de 5, pero tarda entre 6 y 15 s. |
| Criterios y ejemplos de frases + `format` con `enum` + temperatura 0 | 5 de 7, pero `malestar` no salía nunca. |
| Más ejemplos de frases | Arreglaba `enuig` pero estropeaba `alegria`: el modelo es muy sensible a los ejemplos. |
| **Comentario al principio y una frase de criterio por etiqueta, sin ejemplos** + `format` + temperatura 0 | **8 de 10** en una batería de frases y 5 de 5 en la prueba final. Detecta `malestar`. |

Nos hemos quedado con la última. Dos detalles han sido clave: la salida estructurada (`format`), que obliga a responder con una etiqueta de la lista, y quitar la frase «si el sentiment no és clar, respon neutralitat», que hacía que el modelo eligiera casi siempre esa etiqueta.

**Ajuste del prompt de respuesta.**

| Variante | Resultado |
|---|---|
| Prompt inicial, con la lista de tonos | Copiaba palabras de las instrucciones («M'empàtic i oferim ajuda…»). |
| Instrucciones y tres ejemplos de respuesta | Frases correctas, pero casi todas empezaban por «Moltes gràcies…». |
| Descripción del tono + un ejemplo por sentimiento | Copiaba siempre el primer ejemplo, también en las quejas. |
| **Una respuesta modelo para cada sentimiento** y «escriu una resposta semblant al model de {sentiment}» | 4 de 4 correctas y estables en dos pasadas. |

**Limitación conocida:** `qwen3:0.6b` es un modelo muy pequeño. Con frases distintas de las probadas se puede confundir, sobre todo entre `enuig` y `malestar`, y las respuestas se parecen mucho a las respuestas modelo del prompt. Desde el panel se puede poner un modelo mayor (por ejemplo, `qwen3:1.7b`) a cambio de más tiempo de respuesta. Si se cambian las etiquetas en el panel, también hay que adaptar los criterios del prompt de análisis y las respuestas modelo.

---

## 2. Ejercicio 4 · Documentación del plugin para la memoria

### 2.1 Descripción funcional

El módulo **CC Sentiment** (`cc_sentiment`) añade al blog del despacho una atención automática a los comentarios:

1. Un cliente registrado publica un comentario en un artículo.
2. El módulo guarda el texto del comentario en una tabla propia.
3. Envía el texto a un modelo de IA local (Ollama, `qwen3:0.6b`), que lo clasifica en una de las etiquetas configuradas: `alegria`, `malestar`, `neutralitat`, `enuig` o `sorpresa`.
4. Pide al mismo modelo una respuesta breve (máximo 200 caracteres) con el tono adecuado a ese sentimiento.
5. Publica la respuesta como contestación al comentario, firmada por el usuario `assistent_cc` y con el asunto «Resposta automàtica».

El administrador puede cambiar desde un panel las etiquetas, la dirección de la API, el modelo y los dos prompts, sin tocar el código. Si la IA no está disponible, el comentario del cliente se publica igualmente y el fallo queda registrado.

### 2.2 Documentación técnica

#### Ficheros

| Fichero | Función |
|---|---|
| `cc_sentiment.info.yml` | Datos del módulo. Compatible con Drupal 10 y 11; depende de `node` y `comment`. |
| `cc_sentiment.install` | `hook_schema()` (tabla `cc_sentiment_log`), `hook_install()` (crea `assistent_cc`) y `hook_uninstall()` (lo borra). |
| `cc_sentiment.module` | Toda la lógica: `cc_sentiment_comment_insert()` (captura y proceso), `cc_sentiment_ask_ollama()` (petición a Ollama) y `cc_sentiment_publish_reply()` (publica la respuesta). |
| `cc_sentiment.routing.yml` | Ruta del panel `/admin/config/services/cc-sentiment`, con el permiso `administer site configuration`. |
| `cc_sentiment.links.menu.yml` | Enlace al panel en Configuració → Serveis web. |
| `config/install/cc_sentiment.settings.yml` | Valores por defecto de la configuración. |
| `config/schema/cc_sentiment.schema.yml` | Tipos de cada clave de la configuración. |
| `src/Form/SettingsForm.php` | Formulario del panel (`ConfigFormBase`) con sus validaciones. |

#### Tabla `cc_sentiment_log`

| Campo | Tipo | Contenido |
|---|---|---|
| `id` | serial | Clave primaria. |
| `cid` | int | Id del comentario original. |
| `nid` | int | Id del artículo. |
| `uid` | int | Autor del comentario. |
| `text` | varchar(500) | Texto capturado, sin HTML. |
| `sentiment` | varchar(64) | Etiqueta detectada (NULL hasta que se analiza). |
| `response` | varchar(255) | Respuesta generada (NULL hasta que se genera). |
| `status` | varchar(16) | `pendent`, `ok` o `error`. |
| `created` / `changed` | int | Fechas de creación y de última modificación. |

#### Configuración

`cc_sentiment.settings`, con las claves `sentiments`, `api_url`, `model`, `prompt_sentiment` y `prompt_response` (ver apartado 1.4).

#### Diagrama de flujo

```mermaid
flowchart TD
    A[El cliente publica un comentario] --> B[Drupal guarda el comentario]
    B --> C[hook_comment_insert]
    C --> D{¿Nodo que no es article<br/>o autor assistent_cc?}
    D -- Sí --> Z[No se hace nada]
    D -- No --> E[Quitar HTML y cortar a 500 caracteres]
    E --> F[INSERT en cc_sentiment_log<br/>status = pendent]
    F --> G[Ollama: análisis de sentimiento<br/>format enum, temperatura 0]
    G --> H[Ollama: generar respuesta]
    H --> I[Limpiar y cortar a 200 caracteres]
    I --> J[Crear comentario hijo<br/>autor assistent_cc]
    J --> K[UPDATE sentiment, response<br/>status = ok]
    G -. error .-> X[UPDATE status = error<br/>registro en el log]
    H -. error .-> X
```

### 2.3 Guía de instalación y uso

#### Requisitos

- Drupal 10 u 11 con los módulos `node` y `comment` activos y un tipo de contenido `article` con un campo de comentarios. En Drupal 11.4, si el sitio se ha instalado con el perfil `standard`, hay que aplicar antes la recipe de core: `drush recipe core/recipes/article_comment`.
- Un servidor Ollama accesible desde Drupal, con el modelo descargado (`ollama pull qwen3:0.6b`). Hace falta una versión de Ollama con salida estructurada (campo `format`).
- Drush, para activar el módulo desde la terminal.

#### Instalación

1. Copiar la carpeta `cc_sentiment` en `web/modules/custom/`.
2. Activar el módulo: `drush en cc_sentiment -y` y `drush cr`. Se crean la tabla `cc_sentiment_log` y el usuario `assistent_cc`.
3. Dar a los usuarios autenticados los permisos `access comments`, `post comments` y `skip comment approval`, y a los anónimos `access comments`, para que vean las respuestas.
4. Revisar la configuración en **Configuració → Serveis web → CC Sentiment** y adaptar la `api_url` al nombre o la IP del servidor de Ollama.

#### Uso

- **Cliente:** escribe un comentario en un artículo. Al cabo de unos segundos, la página muestra su comentario y, debajo, la respuesta automática.
- **Administrador:** desde el panel puede cambiar las etiquetas (una por línea), la URL de la API, el modelo y los prompts. Los cambios se aplican al siguiente comentario. Para consultar el historial: `SELECT * FROM cc_sentiment_log`. Los errores se ven en **Informes → Missatges recents**, filtrando por el tipo `cc_sentiment`.

#### Desinstalación

`drush pm:uninstall cc_sentiment` borra la tabla, la configuración y el usuario `assistent_cc`. Al borrar el usuario, Drupal también elimina las respuestas automáticas que había publicado.

### 2.4 Anexo · Código fuente comentado

#### 2.4.1 Lectura de los parámetros de configuración

Los parámetros se leen en dos sitios: el formulario del panel, que los muestra y los guarda, y el `.module`, que los lee cada vez que procesa un comentario.

**Formulario del panel** (`src/Form/SettingsForm.php`, fragmento):

```php
protected function getEditableConfigNames() {
  return ['cc_sentiment.settings'];
}

public function buildForm(array $form, FormStateInterface $form_state) {
  $config = $this->config('cc_sentiment.settings');

  $form['sentiments'] = [
    '#type' => 'textarea',
    '#title' => 'Sentiments',
    '#description' => 'Etiquetes que pot retornar la IA, una per línia.',
    // A la configuració és una llista; al formulari, una etiqueta per línia.
    '#default_value' => implode("\n", $config->get('sentiments')),
    '#rows' => 6,
    '#required' => TRUE,
  ];
  $form['api_url'] = [
    '#type' => 'url',
    '#title' => "URL de l'API d'Ollama",
    '#default_value' => $config->get('api_url'),
    '#required' => TRUE,
  ];
  // ... model, prompt_sentiment i prompt_response, igual ...
  return parent::buildForm($form, $form_state);
}

public function validateForm(array &$form, FormStateInterface $form_state) {
  $prompt = $form_state->getValue('prompt_sentiment');
  if (!str_contains($prompt, '{llista_sentiments}') || !str_contains($prompt, '{text_usuari}')) {
    $form_state->setErrorByName('prompt_sentiment', 'El prompt ha de contenir {llista_sentiments} i {text_usuari}.');
  }
  // ... el mateix per a prompt_response amb {sentiment} i {text_usuari} ...
}

public function submitForm(array &$form, FormStateInterface $form_state) {
  // Passem el text del textarea a una llista: una etiqueta per línia,
  // en minúscules i sense línies buides.
  $sentiments = [];
  foreach (explode("\n", $form_state->getValue('sentiments')) as $line) {
    $line = strtolower(trim($line));
    if ($line != '') {
      $sentiments[] = $line;
    }
  }

  $this->config('cc_sentiment.settings')
    ->set('sentiments', $sentiments)
    ->set('api_url', $form_state->getValue('api_url'))
    ->set('model', $form_state->getValue('model'))
    ->set('prompt_sentiment', $form_state->getValue('prompt_sentiment'))
    ->set('prompt_response', $form_state->getValue('prompt_response'))
    ->save();

  parent::submitForm($form, $form_state);
}
```

Paso a paso:

1. `getEditableConfigNames()` indica a `ConfigFormBase` qué configuración puede modificar el formulario: `cc_sentiment.settings`.
2. `buildForm()` carga la configuración con `$this->config()` y pone el valor actual de cada clave como `#default_value`. La lista de sentimientos se convierte en texto, una etiqueta por línea, con `implode()`.
3. Drupal comprueba solo los campos obligatorios (`#required`) y que la URL sea válida (`'#type' => 'url'`). En `validateForm()` comprobamos que cada prompt contenga sus variables. Si falta alguna, `setErrorByName()` marca el campo en rojo y no se guarda nada.
4. `submitForm()` separa el texto de los sentimientos por líneas con `explode()`, lo pasa a minúsculas, quita las líneas vacías y guarda todos los valores con `set()` y `save()`.

**Lectura desde el módulo** (`cc_sentiment.module`):

```php
$config = \Drupal::config('cc_sentiment.settings');
$sentiments = $config->get('sentiments');
// ...
$prompt = str_replace(
  ['{llista_sentiments}', '{text_usuari}'],
  [implode(', ', $sentiments), $text],
  $config->get('prompt_sentiment')
);
```

`\Drupal::config()` devuelve la configuración guardada desde el panel y `get()` lee cada clave. Se lee cada vez que llega un comentario, de modo que un cambio del panel se aplica al siguiente comentario sin vaciar la caché. `str_replace()` cambia las variables `{llista_sentiments}` y `{text_usuari}` del prompt por las etiquetas separadas por comas y por el texto del cliente.

#### 2.4.2 Captura del texto

**Hook** (`cc_sentiment.module`, primera parte de `cc_sentiment_comment_insert()`):

```php
function cc_sentiment_comment_insert(CommentInterface $comment) {
  // Només comentaris d'articles.
  $node = $comment->getCommentedEntity();
  if ($node->getEntityTypeId() != 'node' || $node->bundle() != 'article') {
    return;
  }

  // No processem les respostes del nostre assistent (evita un bucle infinit).
  if ($comment->getOwner()->getAccountName() == 'assistent_cc') {
    return;
  }

  // Text del comentari, sense HTML i com a màxim 500 caràcters.
  $text = strip_tags($comment->get('comment_body')->value);
  $text = mb_substr(trim($text), 0, 500);
  if ($text == '') {
    return;
  }

  // 1. Guardem el text a la nostra taula amb l'estat "pendent".
  $database = \Drupal::database();
  $id = $database->insert('cc_sentiment_log')
    ->fields([
      'cid' => $comment->id(),
      'nid' => $node->id(),
      'uid' => $comment->getOwnerId(),
      'text' => $text,
      'status' => 'pendent',
      'created' => time(),
      'changed' => time(),
    ])
    ->execute();
  // ... continua a l'apartat 2.4.3 ...
}
```

Paso a paso:

1. El nombre de la función (`cc_sentiment_` + `comment_insert`) es lo que hace que sea un hook: Drupal la llama sola cada vez que se guarda un comentario nuevo, cuando ya tiene id.
2. Con `getCommentedEntity()` obtenemos el nodo comentado. Si no es un `article`, no hacemos nada.
3. Si el autor del comentario es `assistent_cc`, tampoco: si no, cada respuesta automática generaría otra respuesta, y así sin fin.
4. Leemos el cuerpo del comentario (`comment_body`), quitamos las etiquetas HTML con `strip_tags()` y lo cortamos a 500 caracteres. Usamos `mb_substr()` y no `substr()` porque cuenta caracteres y no bytes, y así no parte letras como «à» o «ç».
5. Insertamos la fila con la API de base de datos de Drupal (`\Drupal::database()->insert()`), que escapa los valores y evita la inyección SQL. `execute()` devuelve el id de la fila, que usamos después para actualizarla.

#### 2.4.3 Envío a la API de IA y tratamiento de la respuesta

**Construcción y envío de la petición** (`cc_sentiment_ask_ollama()`):

```php
function cc_sentiment_ask_ollama($prompt, $sentiments = NULL) {
  $config = \Drupal::config('cc_sentiment.settings');

  $body = [
    'model' => $config->get('model'),
    'prompt' => $prompt,
    // Volem tota la resposta de cop i sense el "raonament" del model.
    'stream' => FALSE,
    'think' => FALSE,
    // Temperatura baixa: respostes més previsibles.
    'options' => ['temperature' => 0.2],
  ];

  if ($sentiments) {
    $body['format'] = [
      'type' => 'object',
      'properties' => [
        'sentiment' => ['type' => 'string', 'enum' => $sentiments],
      ],
      'required' => ['sentiment'],
    ];
    $body['options']['temperature'] = 0;
  }

  // Petició POST a l'API d'Ollama. Si falla, llança una excepció.
  $response = \Drupal::httpClient()->post($config->get('api_url'), [
    'json' => $body,
    'timeout' => 90,
  ]);

  $data = json_decode($response->getBody(), TRUE);
  return $data['response'] ?? '';
}
```

1. Se leen el modelo y la URL de la configuración.
2. Se construye el cuerpo de la petición: `stream: false` para recibir una sola respuesta completa en lugar de trozos; `think: false` para que qwen3 no escriba su razonamiento; y la temperatura (cuanto más baja, más previsible).
3. Si la función recibe la lista de sentimientos (solo en el análisis), se añade `format`: un esquema JSON que obliga al modelo a responder `{"sentiment": "..."}` con una de las etiquetas de la lista (`enum`). La temperatura baja a 0.
4. Se envía con el cliente HTTP de Drupal. La opción `json` convierte el array en JSON y pone la cabecera `Content-Type: application/json`. Si Ollama no responde en 90 s o no se puede conectar, se lanza una excepción, que recoge el `try/catch` del hook.
5. Se decodifica el JSON de Ollama con `json_decode()` y se devuelve el campo `response`, que es el texto generado por el modelo.

**Extracción de la etiqueta y de la respuesta, y publicación** (resto de `cc_sentiment_comment_insert()` y `cc_sentiment_publish_reply()`):

```php
try {
  // 2. Anàlisi del sentiment.
  $prompt = str_replace(['{llista_sentiments}', '{text_usuari}'],
    [implode(', ', $sentiments), $text], $config->get('prompt_sentiment'));
  $answer = cc_sentiment_ask_ollama($prompt, $sentiments);
  $sentiment = json_decode($answer, TRUE)['sentiment'] ?? '';
  // Si la IA retorna una etiqueta que no és de la llista, posem neutralitat.
  if (!in_array($sentiment, $sentiments)) {
    $sentiment = 'neutralitat';
  }

  // 3. Resposta adaptada al sentiment (màxim 200 caràcters).
  $prompt = str_replace(['{sentiment}', '{text_usuari}'],
    [$sentiment, $text], $config->get('prompt_response'));
  $reply = trim(cc_sentiment_ask_ollama($prompt), " \n\"");
  $reply = mb_substr($reply, 0, 200);
  if ($reply == '') {
    throw new \Exception('La IA ha retornat una resposta buida.');
  }

  // 4. Publiquem la resposta i marquem el registre com a "ok".
  cc_sentiment_publish_reply($comment, $reply);
  $database->update('cc_sentiment_log')
    ->fields(['sentiment' => $sentiment, 'response' => $reply, 'status' => 'ok', 'changed' => time()])
    ->condition('id', $id)
    ->execute();
}
catch (\Exception $e) {
  $database->update('cc_sentiment_log')
    ->fields(['status' => 'error', 'changed' => time()])
    ->condition('id', $id)
    ->execute();
  \Drupal::logger('cc_sentiment')->error('Error amb Ollama: @msg', ['@msg' => $e->getMessage()]);
}

function cc_sentiment_publish_reply(CommentInterface $comment, $reply) {
  $users = \Drupal::entityTypeManager()->getStorage('user')
    ->loadByProperties(['name' => 'assistent_cc']);
  $assistent = reset($users);

  Comment::create([
    'entity_type' => 'node',
    'entity_id' => $comment->getCommentedEntityId(),
    'field_name' => $comment->getFieldName(),
    'comment_type' => $comment->bundle(),
    // pid = comentari original, perquè la resposta surti dins del fil.
    'pid' => $comment->id(),
    'uid' => $assistent->id(),
    'subject' => 'Resposta automàtica',
    'comment_body' => ['value' => $reply, 'format' => 'plain_text'],
    'status' => 1,
  ])->save();
}
```

1. **Etiqueta:** la respuesta del análisis es un JSON como `{"sentiment": "enuig"}`. Con `json_decode()` lo pasamos a array y leemos `sentiment`. Con `in_array()` comprobamos que sea una etiqueta de la lista; si no, guardamos `neutralitat`. Así en la tabla nunca hay una etiqueta inventada.
2. **Respuesta:** se rellena el segundo prompt con el sentimiento y el texto, y se pide a Ollama sin `format`, porque queremos texto libre. Con `trim()` quitamos espacios, saltos de línea y comillas de los extremos, y con `mb_substr()` lo cortamos a 200 caracteres. Una respuesta vacía se trata como error.
3. **Publicación:** buscamos el usuario `assistent_cc` por su nombre y creamos un comentario nuevo con `Comment::create()`: mismo artículo y campo, `pid` igual al comentario original para que salga en el hilo, y formato `plain_text`, que muestra el texto tal cual y evita que la IA pueda insertar HTML en la página.
4. **Registro:** si todo ha ido bien, actualizamos la fila con el sentimiento, la respuesta y `status = ok`. Si algo falla en cualquiera de los pasos, el `catch` la deja en `error` y apunta el mensaje en el log de Drupal. El comentario del cliente no se pierde porque ya se había guardado antes de llamar al hook.

---

## 3. Planificación · Tareas de la parte 2
<!-- PENDIENTE: D5 -->

## 4. Guion del vídeo de demostración

Duración prevista: unos 4 minutos. Se graba la pantalla de la máquina de ISARD con dos ventanas preparadas: el navegador (sesión de `client_prova` en una ventana normal y la del administrador en otra) y una terminal en la carpeta del proyecto.

**Antes de grabar:** entorno levantado (`docker compose ps`), artículo «Què fer si reps una carta de reclamació de deute» abierto y una consulta de la tabla preparada en la terminal:
`docker compose exec db sh -c 'mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE" -t -e "SELECT id, cid, LEFT(text,30) AS text, sentiment, LEFT(response,45) AS response, status FROM cc_sentiment_log ORDER BY id DESC LIMIT 3"'`

| Tiempo | Qué se enseña | Qué se dice |
|---|---|---|
| 0:00–0:30 | El artículo del blog en el frontal. | «Somos el equipo del proyecto de Coll & Capitán Advocats. Vamos a enseñar el módulo CC Sentiment: cuando un cliente comenta un artículo, una IA local analiza el sentimiento y publica una respuesta adaptada.» |
| 0:30–1:15 | **1. Un usuario crea un comentario.** Con la sesión de `client_prova`, pulsar «Afegeix un nou comentari» (el formulario se abre en su propia página), escribir: «Moltes gràcies per l'article, m'ha estat molt útil per entendre què he de fer.» y pulsar «Desa». | «Estamos conectados como un cliente registrado. Escribimos un comentario de agradecimiento. Al guardarlo, Drupal ejecuta nuestro hook y el módulo llama a Ollama. Tarda unos segundos porque el modelo se ejecuta en CPU.» |
| 1:15–2:00 | **2. Texto guardado en la tabla.** En la terminal, ejecutar la consulta preparada. Señalar la columna `text`. | «El texto del comentario se ha guardado en nuestra tabla propia, cc_sentiment_log, sin etiquetas HTML y como máximo con 500 caracteres.» |
| 2:00–2:30 | **3. Etiqueta de sentimiento.** En la misma salida, señalar `sentiment` y `status = ok`. | «La IA lo ha clasificado como alegria, una de las etiquetas configuradas. El estado ok indica que todo el proceso ha terminado bien.» |
| 2:30–3:15 | **4. Respuesta publicada.** Volver al navegador y bajar hasta el comentario: debajo aparece la «Resposta automàtica» de `assistent_cc`. | «La respuesta se ha publicado como contestación dentro del hilo, firmada por el usuario assistent_cc. Tiene un tono de agradecimiento porque el sentimiento era alegria, y no da asesoramiento jurídico concreto.» |
| 3:15–4:00 | **5. Panel de configuración.** Con la sesión del administrador, abrir Configuració → Serveis web → CC Sentiment. Recorrer los campos. | «Desde este panel el despacho puede cambiar las etiquetas de sentimiento, la URL de la API de Ollama, el modelo y los dos prompts, sin tocar el código. Los prompts tienen que contener sus variables; si no, el formulario no deja guardar. Los cambios se aplican al siguiente comentario.» |

Si sobra tiempo, se puede añadir un segundo comentario de queja para enseñar una respuesta con disculpas.

## 5. Preparación de la defensa
<!-- PENDIENTE: D7 -->

## 6. Guion de la reunión con el cliente (mi parte)
<!-- PENDIENTE: D6 -->
