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

Hemos elegido capturar los **comentarios de los artículos del blog jurídico** (comentarios en nodos de tipo `article`).

- **Encaja con el negocio:** los clientes y lectores del despacho comentan los artículos para plantear dudas, agradecer la información o quejarse. Es el punto de contacto público donde una respuesta rápida y con el tono adecuado mejora la imagen y la atención del despacho.
- **Encaja con Drupal:** los comentarios son entidades del núcleo, con un hook propio (`hook_comment_insert`) que se ejecuta cuando se guarda un comentario nuevo. Además, admiten hilos, de modo que la respuesta automática se publica justo debajo del comentario al que contesta.
- **Texto adecuado para la IA:** son textos cortos y escritos por personas, en los que tiene sentido detectar una emoción. Otros elementos, como el contenido de los nodos, los escribe el propio despacho y no tiene sentido analizarlos.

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
| `cc_sentiment.install` | `hook_schema()` (tabla `cc_sentiment_log`), `hook_install()` (crea `assistent_cc`) y `hook_uninstall()` (lo elimina). |
| `cc_sentiment.module` | `hook_comment_insert()`: pasa cada comentario nuevo al servicio `cc_sentiment.processor`. |
| `cc_sentiment.routing.yml` | Ruta del panel `/admin/config/services/cc-sentiment`, con el permiso `administer site configuration`. |
| `cc_sentiment.links.menu.yml` | Enlace al panel en Configuració → Serveis web. |
| `cc_sentiment.services.yml` | Declara los servicios del módulo y el canal de log `cc_sentiment`. |
| `config/install/cc_sentiment.settings.yml` | Valores por defecto de la configuración. |
| `config/schema/cc_sentiment.schema.yml` | Tipos de cada clave de la configuración. |
| `src/Form/SettingsForm.php` | Formulario del panel (`ConfigFormBase`) con sus validaciones. |
| `src/OllamaClient.php` | Peticiones HTTP a la API `/api/generate` de Ollama. |
| `src/OllamaException.php` | Excepción para los errores de comunicación con Ollama. |
| `src/SentimentProcessor.php` | Orquesta el proceso: guardar → analizar → responder → publicar. |

#### Servicios

| Servicio | Clase | Dependencias |
|---|---|---|
| `logger.channel.cc_sentiment` | canal de log de Drupal | — |
| `cc_sentiment.ollama_client` | `OllamaClient` | `http_client`, `config.factory`, canal de log |
| `cc_sentiment.processor` | `SentimentProcessor` | `database`, `config.factory`, `state`, `entity_type.manager`, `datetime.time`, `cc_sentiment.ollama_client`, canal de log |

Las dependencias se inyectan por el constructor, como recomienda Drupal, en lugar de llamar a `\Drupal::service()` dentro de las clases. Así el código es más fácil de probar y de cambiar.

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

`cc_sentiment.settings`, con las claves `sentiments`, `api_url`, `model`, `prompt_sentiment` y `prompt_response` (ver apartado 1.4). El uid de `assistent_cc` se guarda en el State API (`cc_sentiment.bot_uid`), porque es un dato propio de cada instalación y no se debe exportar con la configuración.

#### Diagrama de flujo

```mermaid
flowchart TD
    A[El cliente publica un comentario] --> B[Drupal guarda el comentario]
    B --> C[hook_comment_insert]
    C --> D{¿Autor assistent_cc<br/>o nodo que no es article?}
    D -- Sí --> Z[No se hace nada]
    D -- No --> E[Quitar HTML y cortar a 500 caracteres]
    E --> F[INSERT en cc_sentiment_log<br/>status = pendent]
    F --> G[Ollama: análisis de sentimiento<br/>format enum, temperatura 0]
    G --> H[Validar la etiqueta<br/>UPDATE sentiment]
    H --> I[Ollama: generar respuesta]
    I --> J[Limpiar y cortar a 200 caracteres<br/>UPDATE response]
    J --> K[Crear comentario hijo<br/>autor assistent_cc]
    K --> L[UPDATE status = ok]
    G -. error .-> X[UPDATE status = error<br/>registro en el log]
    I -. error .-> X
    K -. error .-> X
```

### 2.3 Guía de instalación y uso

#### Requisitos

- Drupal 10 u 11 con los módulos `node` y `comment` activos y un tipo de contenido `article` con un campo de comentarios. En Drupal 11.4, si el sitio se ha instalado con el perfil `standard`, hay que aplicar antes la recipe de core: `drush recipe core/recipes/article_comment`.
- Un servidor Ollama accesible desde Drupal, con el modelo descargado (`ollama pull qwen3:0.6b`). Hace falta una versión de Ollama con salida estructurada (campo `format`).
- Drush, para activar el módulo desde la terminal.

#### Instalación

1. Copiar la carpeta `cc_sentiment` en `web/modules/custom/`.
2. Activar el módulo: `drush en cc_sentiment -y` y `drush cr`. Se crean la tabla `cc_sentiment_log` y el usuario `assistent_cc`.
3. Dar a los usuarios autenticados los permisos `access comments`, `post comments` y `skip comment approval`. Si los comentarios necesitan aprobación, la respuesta automática también se guarda sin publicar, igual que el comentario original.
4. Revisar la configuración en **Configuració → Serveis web → CC Sentiment** y adaptar la `api_url` al nombre o la IP del servidor de Ollama.

#### Uso

- **Cliente:** escribe un comentario en un artículo. Al cabo de unos segundos, la página muestra su comentario y, debajo, la respuesta automática.
- **Administrador:** desde el panel puede cambiar las etiquetas (una por línea), la URL de la API, el modelo y los prompts. Los cambios se aplican al siguiente comentario. Para consultar el historial: `SELECT * FROM cc_sentiment_log`. Los errores se ven en **Informes → Missatges recents**, filtrando por el tipo `cc_sentiment`.

#### Desinstalación

`drush pm:uninstall cc_sentiment` borra la tabla, la configuración y el usuario `assistent_cc`. Al borrar el usuario, Drupal también elimina las respuestas automáticas que había publicado.

### 2.4 Anexo · Código fuente comentado

#### 2.4.1 Lectura de los parámetros de configuración

Los parámetros se leen en dos sitios: el formulario del panel, que los muestra y los guarda, y los servicios, que los leen cada vez que procesan un comentario.

**Formulario del panel** (`src/Form/SettingsForm.php`, fragmento):

```php
protected function getEditableConfigNames(): array {
  return ['cc_sentiment.settings'];
}

public function buildForm(array $form, FormStateInterface $form_state): array {
  $config = $this->config('cc_sentiment.settings');

  $form['sentiments'] = [
    '#type' => 'textarea',
    '#title' => $this->t('Sentiments'),
    // A la configuració és una llista; al formulari, una etiqueta per línia.
    '#default_value' => implode("\n", $config->get('sentiments') ?? []),
    '#required' => TRUE,
  ];
  $form['api_url'] = [
    '#type' => 'url',
    '#title' => $this->t("URL de l'API d'Ollama"),
    '#default_value' => $config->get('api_url'),
    '#required' => TRUE,
  ];
  // ... model, prompt_sentiment i prompt_response, igual ...
  return parent::buildForm($form, $form_state);
}

public function validateForm(array &$form, FormStateInterface $form_state): void {
  // ...
  $required = [
    'prompt_sentiment' => ['{llista_sentiments}', '{text_usuari}'],
    'prompt_response' => ['{sentiment}', '{text_usuari}'],
  ];
  foreach ($required as $field => $placeholders) {
    $value = (string) $form_state->getValue($field);
    foreach ($placeholders as $placeholder) {
      if (!str_contains($value, $placeholder)) {
        $form_state->setErrorByName($field, $this->t('El prompt ha de contenir @p.', ['@p' => $placeholder]));
      }
    }
  }
}

public function submitForm(array &$form, FormStateInterface $form_state): void {
  $this->config('cc_sentiment.settings')
    ->set('sentiments', $this->parseSentiments($form_state->getValue('sentiments')))
    ->set('api_url', trim($form_state->getValue('api_url')))
    ->set('model', trim($form_state->getValue('model')))
    ->set('prompt_sentiment', $form_state->getValue('prompt_sentiment'))
    ->set('prompt_response', $form_state->getValue('prompt_response'))
    ->save();
  parent::submitForm($form, $form_state);
}
```

Paso a paso:

1. `getEditableConfigNames()` indica a `ConfigFormBase` qué objeto de configuración puede modificar el formulario: `cc_sentiment.settings`.
2. `buildForm()` carga la configuración con `$this->config()` y pone el valor actual de cada clave como `#default_value`. La lista de sentimientos se convierte en texto, una etiqueta por línea, con `implode()`.
3. `validateForm()` comprueba la URL y el modelo y, con el bucle del fragmento, que cada prompt contenga sus variables. Si falta alguna, `setErrorByName()` marca el campo en rojo y no se guarda nada.
4. `submitForm()` vuelve a convertir el texto de los sentimientos en una lista (`parseSentiments()`: minúsculas, sin líneas vacías ni duplicados) y guarda todos los valores con `set()` y `save()`.

**Lectura desde los servicios** (`src/SentimentProcessor.php` y `src/OllamaClient.php`):

```php
$config = $this->configFactory->get('cc_sentiment.settings');
$sentiments = $config->get('sentiments') ?: ['neutralitat'];
$prompt = strtr($config->get('prompt_sentiment'), [
  '{llista_sentiments}' => implode(', ', $sentiments),
  '{text_usuari}' => $text,
]);
```

El servicio `config.factory` se inyecta en el constructor. La configuración se lee en cada llamada (no se guarda en una propiedad), de modo que un cambio del panel se aplica al siguiente comentario. Si la lista de sentimientos estuviera vacía, se usa `neutralitat` para no enviar un prompt sin etiquetas.

#### 2.4.2 Captura del texto

**Hook** (`cc_sentiment.module`):

```php
function cc_sentiment_comment_insert(CommentInterface $comment): void {
  \Drupal::service('cc_sentiment.processor')->process($comment);
}
```

Drupal llama a `hook_comment_insert()` justo después de guardar un comentario nuevo, cuando ya tiene id. El hook solo pasa el comentario al servicio; toda la lógica está en la clase.

**Servicio** (`src/SentimentProcessor.php`, fragmento):

```php
public function process(CommentInterface $comment): void {
  if (!$this->applies($comment)) {
    return;
  }
  $text = $this->extractText($comment);
  if ($text === '') {
    return;
  }
  // 1. Guardar el text capturat (estat "pendent").
  $log_id = $this->saveCapture($comment, $text);
  try {
    // 2–4. Analitzar, respondre i publicar (apartat 2.4.3).
  }
  catch (\Throwable $e) {
    $this->updateLog($log_id, ['status' => 'error']);
    $this->logger->error('Error processant el comentari @cid: @msg', [...]);
  }
}

protected function applies(CommentInterface $comment): bool {
  $bot_uid = (int) $this->state->get('cc_sentiment.bot_uid', 0);
  if ($bot_uid && (int) $comment->getOwnerId() === $bot_uid) {
    return FALSE;
  }
  $entity = $comment->getCommentedEntity();
  return $entity
    && $entity->getEntityTypeId() === 'node'
    && $entity->bundle() === 'article';
}

protected function extractText(CommentInterface $comment): string {
  if (!$comment->hasField('comment_body') || $comment->get('comment_body')->isEmpty()) {
    return '';
  }
  $raw = (string) $comment->get('comment_body')->value;
  $text = html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
  $text = trim(preg_replace('/\s+/u', ' ', $text));
  return mb_substr($text, 0, self::MAX_TEXT);
}

protected function saveCapture(CommentInterface $comment, string $text): int {
  $now = $this->time->getRequestTime();
  return (int) $this->database->insert('cc_sentiment_log')
    ->fields([
      'cid' => (int) $comment->id(),
      'nid' => (int) $comment->getCommentedEntityId(),
      'uid' => (int) $comment->getOwnerId(),
      'text' => $text,
      'status' => 'pendent',
      'created' => $now,
      'changed' => $now,
    ])
    ->execute();
}
```

Paso a paso:

1. `applies()` lee del State el uid de `assistent_cc`. Si el comentario es suyo, no se procesa: así sus respuestas no generan otra respuesta, y esta otra, y así sin fin.
2. También comprueba que el comentario sea de un nodo de tipo `article`. Los comentarios de otros tipos de contenido se ignoran.
3. `extractText()` lee el valor de `comment_body`, quita las etiquetas HTML con `strip_tags()`, convierte las entidades (`&amp;` → `&`), junta los espacios y corta el resultado a 500 caracteres con `mb_substr()`. Se usa `mb_substr()` y no `substr()` porque cuenta caracteres y no bytes, y así no parte letras como «à» o «ç».
4. `saveCapture()` inserta la fila con la API de base de datos de Drupal (sin SQL escrito a mano, con los valores escapados) y devuelve su id, que se usa para ir actualizando la fila en los pasos siguientes.
5. El resto del proceso va dentro de un `try/catch`: si algo falla, la fila queda en `error` y el comentario del cliente sigue guardado.

#### 2.4.3 Envío a la API de IA y tratamiento de la respuesta

**Construcción y envío de la petición** (`src/OllamaClient.php`, fragmento):

```php
public function generate(string $prompt, ?array $format = NULL, float $temperature = 0.2): string {
  $config = $this->configFactory->get('cc_sentiment.settings');
  $url = $config->get('api_url');
  $model = $config->get('model');

  $body = [
    'model' => $model,
    'prompt' => $prompt,
    'stream' => FALSE,
    'think' => FALSE,
    'options' => ['temperature' => $temperature],
  ];
  if ($format !== NULL) {
    $body['format'] = $format;
  }

  try {
    $response = $this->httpClient->request('POST', $url, [
      'json' => $body,
      'timeout' => 90,
      'connect_timeout' => 5,
    ]);
  }
  catch (GuzzleException $e) {
    $this->logger->error("Error de connexió amb Ollama (@url): @msg", [...]);
    throw new OllamaException("No s'ha pogut connectar amb Ollama: " . $e->getMessage(), 0, $e);
  }

  $data = json_decode((string) $response->getBody(), TRUE);
  if (!is_array($data) || !isset($data['response']) || !is_string($data['response'])) {
    throw new OllamaException("La resposta d'Ollama no té el format esperat.");
  }
  $text = preg_replace('#<think>.*?</think>#s', '', $data['response']);
  return trim($text);
}
```

1. Se leen la URL y el modelo de la configuración.
2. Se construye el cuerpo JSON: `stream: false` para recibir una sola respuesta completa en lugar de trozos; `think: false` para que qwen3 no escriba su razonamiento; y la temperatura (cuanto más baja, más previsible). Si se pasa un esquema en `$format`, se añade para pedir una salida estructurada.
3. Se envía con el cliente HTTP de Drupal (Guzzle). La opción `json` convierte el array en JSON y pone la cabecera `Content-Type`. Si Ollama no responde en 5 s (conexión) o 90 s (respuesta), Guzzle lanza una excepción, que se registra y se convierte en `OllamaException`.
4. Se decodifica la respuesta y se comprueba que tenga el campo `response`. Si aparece un bloque `<think>…</think>`, se elimina.

**Extracción de la etiqueta** (`src/SentimentProcessor.php`):

```php
$format = [
  'type' => 'object',
  'properties' => ['sentiment' => ['type' => 'string', 'enum' => $sentiments]],
  'required' => ['sentiment'],
];
$answer = $this->ollama->generate($prompt, $format, 0.0);
$data = json_decode($answer, TRUE);
if (is_array($data) && isset($data['sentiment']) && is_string($data['sentiment'])) {
  $answer = $data['sentiment'];
}
return $this->matchSentiment($answer, $sentiments);

public function matchSentiment(string $answer, array $sentiments): string {
  $clean = mb_strtolower($answer);
  $clean = preg_replace('/[\s\p{P}]+/u', '', $clean);
  if (in_array($clean, $sentiments, TRUE)) {
    return $clean;
  }
  foreach ($sentiments as $label) {
    if (str_contains($clean, $label)) {
      return $label;
    }
  }
  return in_array('neutralitat', $sentiments, TRUE) ? 'neutralitat' : reset($sentiments);
}
```

1. El esquema `$format` obliga al modelo a responder un JSON `{"sentiment": "..."}` cuyo valor sea una de las etiquetas configuradas (`enum`). La temperatura es 0 para que la clasificación sea estable.
2. Se lee el campo `sentiment` del JSON. Si el modelo no hubiera respetado el formato, se trabaja con el texto tal cual.
3. `matchSentiment()` es una segunda protección: pasa la respuesta a minúsculas y quita espacios y signos de puntuación (`\p{P}`). Si coincide con una etiqueta, se usa; si la contiene, se usa la etiqueta encontrada; y si no hay ninguna, se usa `neutralitat`. Así en la tabla nunca se guarda una etiqueta que no esté en la lista.

**Extracción del texto de la respuesta y publicación**:

```php
$reply = $this->ollama->generate($prompt);
$reply = trim(preg_replace('/\s+/u', ' ', $reply));
$reply = trim($reply, " \"'«»“”");
if ($reply === '') {
  throw new OllamaException('La IA ha retornat una resposta buida.');
}
$reply = $this->truncateWords($reply, 200);

$this->entityTypeManager->getStorage('comment')->create([
  'entity_type' => $comment->getCommentedEntityTypeId(),
  'entity_id' => $comment->getCommentedEntityId(),
  'field_name' => $comment->getFieldName(),
  'comment_type' => $comment->bundle(),
  'pid' => $comment->id(),
  'uid' => $bot_uid,
  'subject' => 'Resposta automàtica',
  'comment_body' => ['value' => $reply, 'format' => 'plain_text'],
  'status' => $comment->isPublished() ? 1 : 0,
])->save();
```

1. Se pide la respuesta con el prompt de respuesta, sin esquema (texto libre) y con temperatura 0,2.
2. Se juntan los espacios y saltos de línea, y se quitan las comillas que a veces pone el modelo al principio y al final. Una respuesta vacía se trata como error.
3. `truncateWords()` corta a 200 caracteres y retrocede hasta el último espacio, para no dejar una palabra a medias.
4. Se crea el comentario de respuesta con la API de entidades: mismo artículo y campo, `pid` igual al comentario original (para que salga en el hilo), autor `assistent_cc` y formato `plain_text`, que muestra el texto tal cual y evita que la IA pueda insertar HTML en la página.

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
| 0:30–1:15 | **1. Un usuario crea un comentario.** Con la sesión de `client_prova`, escribir en el artículo: «Moltes gràcies per l'article, m'ha estat molt útil per entendre què he de fer.» y pulsar «Desa». | «Estamos conectados como un cliente registrado. Escribimos un comentario de agradecimiento. Al guardarlo, Drupal ejecuta nuestro hook y el módulo llama a Ollama. Tarda unos segundos porque el modelo se ejecuta en CPU.» |
| 1:15–2:00 | **2. Texto guardado en la tabla.** En la terminal, ejecutar la consulta preparada. Señalar la columna `text`. | «El texto del comentario se ha guardado en nuestra tabla propia, cc_sentiment_log, sin etiquetas HTML y como máximo con 500 caracteres.» |
| 2:00–2:30 | **3. Etiqueta de sentimiento.** En la misma salida, señalar `sentiment` y `status = ok`. | «La IA lo ha clasificado como alegria, una de las etiquetas configuradas. El estado ok indica que todo el proceso ha terminado bien.» |
| 2:30–3:15 | **4. Respuesta publicada.** Volver al navegador y bajar hasta el comentario: debajo aparece la «Resposta automàtica» de `assistent_cc`. | «La respuesta se ha publicado como contestación dentro del hilo, firmada por el usuario assistent_cc. Tiene un tono de agradecimiento porque el sentimiento era alegria, y no da asesoramiento jurídico concreto.» |
| 3:15–4:00 | **5. Panel de configuración.** Con la sesión del administrador, abrir Configuració → Serveis web → CC Sentiment. Recorrer los campos. | «Desde este panel el despacho puede cambiar las etiquetas de sentimiento, la URL de la API de Ollama, el modelo y los dos prompts, sin tocar el código. Los prompts tienen que contener sus variables; si no, el formulario no deja guardar. Los cambios se aplican al siguiente comentario.» |

Si sobra tiempo, se puede añadir un segundo comentario de queja para enseñar una respuesta con disculpas.

## 5. Preparación de la defensa
<!-- PENDIENTE: D7 -->

## 6. Guion de la reunión con el cliente (mi parte)
<!-- PENDIENTE: D6 -->
