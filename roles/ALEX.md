# Rol: Alex · CMS Developer & QA + Project Manager · Ejercicio 1 (módulo de análisis de sentimiento) + su parte del Ejercicio 4 (documentación del plugin, memoria, planificación y documento de entrega)

Rama de trabajo: `plugin`. Los pasos de este fichero están repetidos como lista en `estado/alex.md`. Márcalos allí con la fecha a medida que los termines.

Entorno de desarrollo: `docker-compose.yml`, en la raíz del repositorio (basado en el compose que Oriol pasó a Alex).

En este fichero, `dc` significa `docker compose`, ejecutado desde la raíz del repositorio.

---

## Fase A · Entorno de desarrollo

**A1. Requisitos de la máquina.** Comprueba que existen `docker`, `git`, `xterm`, `import` (ImageMagick) y `xdotool`, y que hay entorno gráfico (`echo $DISPLAY`).
- Si falta algo → ACCIÓN TUYA: `sudo herramientas/preparar_maquina.sh`.

**A2. Revisar el compose de desarrollo** contra el contrato:
- servicios `drupal`, `db`, `ollama` y `ollama-init`;
- un *bind mount* de `./modules/custom` a `/opt/drupal/web/modules/custom`.

Explica en el apartado 1.1 de tu documento, en texto y con frases cortas, para qué sirve cada servicio del compose (el fichero no lleva comentarios). Si algo no coincide, explica la diferencia. Si te impide avanzar, corrígelo en tu rama; en cualquier caso, apúntalo como petición para Oriol.

**A3. Levantar el entorno.**
- Libera el puerto 8080 antes de arrancar. Mira qué lo usa con `docker ps --filter publish=8080` y `ss -ltnp | grep :8080`.
  - Si es un contenedor de otra práctica (por ejemplo `drupal-dev` de la AC03), páralo con `docker stop <nombre>` y evita que vuelva a coger el puerto al reiniciar la VM con `docker update --restart=no <nombre>`. Solo `stop`: nunca `down -v` ni `rm`, para no perder sus datos.
  - Si es otro proceso que no es Docker, para y avisa a Alex.
  - Apunta en la documentación qué estaba ocupando el puerto y cómo lo has resuelto.
- Si no existe `.env`, créalo a partir de `.env.example` y sustituye las dos contraseñas por valores aleatorios (`openssl rand -hex 16`). No muestres el contenido de `.env`.
- Ejecuta `dc up -d`.
- Captura `ex1-01-contenedores-desarrollo` con `dc ps`.

**A4. Modelo de IA.**
- El servicio `ollama-init` descarga `qwen3:0.6b` al levantar el entorno. Espera a que termine (`dc logs -f ollama-init`). Si ha fallado, ejecuta `dc exec ollama ollama pull qwen3:0.6b`.
- Captura `ex1-02-modelo-ollama` con `dc exec ollama ollama list`.

**A5. Conectividad entre Drupal y Ollama.**
- Comprueba que el contenedor de Drupal llega a Ollama con `curl -s http://ollama:11434/api/tags`, ejecutado dentro del contenedor `drupal`.
- Haz también una prueba corta de `/api/generate`, con `"stream": false` y `"think": false`.
- Captura `ex1-03-conexion-drupal-ollama`.

**A6. Drupal instalado y Drush disponible.**
- Si el contenedor no tiene Drush, instálalo con `composer require drush/drush` dentro de `/opt/drupal`.
  - Anota en la documentación que, en desarrollo, este cambio se pierde si se recrea el contenedor.
- Si Drupal no está instalado, instálalo con `drush site:install standard`, usando los datos de la base de datos que hay en las variables de entorno de los contenedores.
  - Pide a Alex el usuario y la contraseña de administrador, o genera una contraseña y díselo.
  - No guardes las credenciales en el repositorio.
- Si ya hay un sitio con contenido, no lo reinstales.

**A7. Datos de prueba.**
- Crea el usuario `client_prova`, con el rol *authenticated*.
- Comprueba que el tipo de contenido `article` tiene comentarios activados y con hilos.
- Comprueba que los usuarios autenticados pueden comentar sin aprobación.
- Crea un artículo de ejemplo del blog del despacho.
- Pide a Alex que inicie sesión en Drupal en el navegador de la máquina, para las capturas web.

---

## Fase B · Módulo: captura y configuración (Tareas 1 y 2)

Código para Drupal 10 y 11 (hooks procedimentales, inyección de dependencias en las clases), sin módulos contrib. Comenta las funciones clave en el código; la explicación larga va en la documentación.

Estructura final:
```
cc_sentiment/
├── cc_sentiment.info.yml          dependencias: drupal:node, drupal:comment
├── cc_sentiment.install           hook_schema, hook_install, hook_uninstall
├── cc_sentiment.module            hook_comment_insert
├── cc_sentiment.routing.yml       ruta del panel (permiso: administer site configuration)
├── cc_sentiment.links.menu.yml    enlace en Configuración → Servicios web
├── cc_sentiment.services.yml      servicios propios + canal de log cc_sentiment
├── config/install/cc_sentiment.settings.yml
├── config/schema/cc_sentiment.schema.yml
└── src/
    ├── Form/SettingsForm.php      ConfigFormBase
    ├── OllamaClient.php           peticiones HTTP a Ollama
    └── SentimentProcessor.php     orquesta: guardar → analizar → responder → publicar
```

**B1. `info.yml` y tabla propia** (`cc_sentiment.install`).

La tabla `cc_sentiment_log` tiene estos campos:

| Campo | Tipo | Notas |
|---|---|---|
| `id` | serial | clave primaria |
| `cid` | int | id del comentario original |
| `nid` | int | id del artículo |
| `uid` | int | autor del comentario |
| `text` | varchar(500) | texto capturado, máximo 500 caracteres |
| `sentiment` | varchar(64) | null hasta que se analiza |
| `response` | varchar(255) | null hasta que se genera |
| `status` | varchar(16) | `pendent`, `ok` o `error` |
| `created` | int | timestamp |
| `changed` | int | timestamp |

- `hook_install` crea el usuario `assistent_cc` (activo, sin roles extra y con contraseña aleatoria) y guarda su uid en el State API (`cc_sentiment.bot_uid`).
- `hook_uninstall` elimina ese usuario y la entrada del State.

**B2. Configuración por defecto** (`config/install/cc_sentiment.settings.yml`) y su esquema. Valores:

- `sentiments`: `[alegria, malestar, neutralitat, enuig, sorpresa]`
- `api_url`: `http://ollama:11434/api/generate`
- `model`: `qwen3:0.6b`
- `prompt_sentiment`:
  ```
  Ets un analista de sentiments del despatx d'advocats Coll & Capitán Advocats. Classifica el comentari d'un client en UNA d'aquestes categories: {llista_sentiments}
  Comentari: "{text_usuari}"
  Instruccions:
  - Respon NOMÉS amb una de les etiquetes de la llista, en minúscules.
  - No afegeixis cap explicació ni signe de puntuació.
  - Si el sentiment no és clar, respon "neutralitat".
  Etiqueta:
  ```
- `prompt_response`:
  ```
  Ets l'assistent d'atenció al client del despatx Coll & Capitán Advocats. Escriu una resposta breu i professional al comentari d'un client.
  Sentiment detectat: {sentiment}
  Comentari: "{text_usuari}"
  Instruccions:
  - Màxim 200 caràcters.
  - Adapta el to: "alegria" → agraït; "malestar" o "enuig" → empàtic i oferint ajuda; "neutralitat" → professional; "sorpresa" → amable i aclaridor.
  - No donis assessorament jurídic concret: si cal, convida el client a demanar cita al despatx.
  - Sense emojis, sense repetir el comentari i sense fórmules d'introducció.
  Resposta:
  ```

**B3. Panel de configuración** (`SettingsForm`, `routing`, `links.menu`). Etiquetas en catalán.
- Los sentimientos se escriben en un *textarea*, uno por línea, y se guardan como lista sin vacíos ni duplicados.
- Validaciones:
  - `api_url` tiene que ser una URL válida;
  - el modelo no puede estar vacío;
  - el prompt de análisis tiene que contener `{llista_sentiments}` y `{text_usuari}`;
  - el de respuesta tiene que contener `{sentiment}` y `{text_usuari}`.

**B4. Captura del comentario** (`hook_comment_insert` → `SentimentProcessor`). En esta fase todavía no se llama a la IA.
- Ignora el comentario si su autor es `assistent_cc`. Así se evita el bucle.
- Ignora el comentario si no es de un nodo `article`.
- Toma el texto de `comment_body`, quita las etiquetas HTML y córtalo a 500 caracteres con `mb_substr`.
- Inserta una fila con `status = pendent`.

**B5. Activar y probar.**
- Ejecuta `drush en cc_sentiment -y` y `drush cr`.
- Haz un comentario de prueba como `client_prova`. Puedes crearlo con `drush php:eval`, porque también dispara el hook.
- Capturas:
  - `ex1-04-estructura-modulo` (`tree` del módulo)
  - `ex1-05-modulo-activado` (`drush pm:list --filter=cc_sentiment`)
  - `ex1-06-tabla-creada` (`DESCRIBE cc_sentiment_log`)
  - `ex1-07-panel-configuracion` (web: `/admin/config/services/cc-sentiment`)
  - `ex1-08-texto-capturado` (`SELECT` de la tabla)
- Commit y `git push origin plugin`.

---

## Fase C · Inteligencia artificial (Tareas 3 y 4)

**C1. `OllamaClient`.** Usa el servicio `http_client` de Drupal (Guzzle) y lee la configuración en cada llamada, para que los cambios del panel se apliquen al momento.
- Hace `POST` a `api_url` con este cuerpo JSON: `{model, prompt, "stream": false, "think": false, "options": {"temperature": 0.2}}`.
- Timeout de 90 s y `connect_timeout` de 5 s.
- Devuelve el campo `response` del JSON. Si aparece un bloque `<think>…</think>`, lo elimina.
- Los errores de red o de formato se lanzan como excepción propia y se registran en el canal de log `cc_sentiment`.

**C2. Análisis de sentimiento.**
- Sustituye `{llista_sentiments}` (las etiquetas separadas por comas) y `{text_usuari}` con `strtr`.
- Normaliza la respuesta: minúsculas, sin espacios, comillas ni puntuación.
- Acepta la respuesta solo si coincide con una etiqueta de la lista. Si no coincide, busca si contiene alguna etiqueta. Si tampoco, usa `neutralitat` (o la primera etiqueta, si `neutralitat` no está en la lista).
- Guarda la etiqueta en la fila.

**C3. Respuesta y publicación.**
- Sustituye `{sentiment}` y `{text_usuari}`, llama a la IA y limpia la respuesta (espacios y comillas).
- Córtala a 200 caracteres sin partir una palabra.
- Guárdala en la fila.
- Crea un comentario hijo, con `pid` igual al comentario original, mismo nodo, campo y tipo, autor `assistent_cc`, asunto «Resposta automàtica», `comment_body` en formato `plain_text` y el mismo estado de publicación que el original.
- Marca la fila con `status = ok`.

**C4. Errores.** Todo el proceso va dentro de un `try/catch`.
- Si falla la IA, el comentario del usuario se guarda igual, la fila queda en `status = error` y se registra el error.
- Nunca se rompe el guardado del comentario.
- Documenta como limitación que el proceso es síncrono: el usuario espera la respuesta de Ollama.

**C5. Pruebas** con tres comentarios de tono distinto (contento, molesto y neutro) del usuario `client_prova`. Capturas:
- `ex1-09-comentarios-prueba` (web: artículo con los comentarios y las respuestas automáticas)
- `ex1-10-registro-completo` (`SELECT id, cid, LEFT(text,40), sentiment, LEFT(response,60), status` de la tabla)
- `ex1-11-cambio-configuracion` (web: el panel con un cambio, por ejemplo una etiqueta nueva o el modelo, guardado)
- `ex1-12-efecto-cambio` (un comentario nuevo que demuestra que el cambio se aplica)

Commit y `git push origin plugin`.

---

## Fase D · Cierre

**D1. Justificación del elemento capturado** (apartado 1.2 del documento). Los clientes del despacho comentan los artículos del blog jurídico con dudas u opiniones, y una respuesta rápida y con el tono adecuado mejora la atención. Los comentarios tienen un hook propio en Drupal y permiten publicar la respuesta como hilo.

**D2. Documentación del plugin para la memoria** (apartado 2):
- descripción funcional;
- documentación técnica (ficheros, servicios, tabla, flujo con un diagrama Mermaid);
- guía de instalación y uso;
- anexo de código comentado con las tres funciones que pide el enunciado:
  - lectura de los parámetros de configuración (`SettingsForm` y el acceso a `cc_sentiment.settings`);
  - captura del texto (`hook_comment_insert` y `SentimentProcessor`);
  - envío a la API de IA (`OllamaClient`: construcción de la petición, envío, tratamiento de la respuesta y extracción de la etiqueta y del texto).

  Para cada una, incluye el fragmento de código y una explicación paso a paso.

**D3. Guion del vídeo de demostración** (apartado 4): de 3 a 5 minutos, con lo que hay que decir y enseñar en cada momento.
1. Un usuario crea un comentario.
2. Se enseña el texto guardado en la tabla.
3. Se enseña la etiqueta de sentimiento.
4. Se enseña la respuesta publicada en el frontal.
5. Se enseña el panel de configuración.

→ ACCIÓN TUYA: grabar el vídeo.

**D4. Entrega a Oriol.**
- En `estado/alex.md`, marca «Plugin listo para integrar».
- Escribe en «Notas para la integración» lo que Oriol tiene que comprobar: la `api_url` según el nombre del servicio, el modelo, que Drush esté en la imagen, que `drush en cc_sentiment` se ejecute al arrancar y los permisos de comentarios.
- `git push origin plugin`.

**D5. Planificación** (Ejercicio 4A, apartado 3): una tabla con las tareas de la Parte 2 de los dos (tarea, fechas de inicio y fin, horas estimadas y responsable), sacada de las fechas de `estado/alex.md` y de `git show origin/docker:estado/oriol.md`. Incluye la asignación de tareas y la valoración del esfuerzo.
→ ACCIÓN TUYA: pasar la tabla al Gantt y a la herramienta de seguimiento de la Parte 1.

**D6. Guion de tu parte del vídeo de la reunión con el cliente** (Ejercicio 4B, apartado 6): máximo 5 minutos, compartiendo tu pantalla. Demostración en directo del plugin: crear un comentario → análisis de sentimiento → respuesta automática publicada.
→ ACCIÓN TUYA: grabar la reunión en Google Meet con Oriol (cada uno comparte pantalla y presenta su parte).

**D7. Preparación de la defensa** (Ejercicio 4C, apartado 5): de 10 a 15 preguntas probables con respuestas cortas, sobre todas las partes del proyecto (también la de Oriol: léela en `origin/docker`).
- Ejemplos: por qué comentarios, por qué `qwen3:0.6b`, qué pasa si Ollama no responde, cómo se evita el bucle, qué hace cada buena práctica del Dockerfile, cómo funciona el balanceador.

**D8. Ampliación de la memoria y documento de entrega** (Ejercicio 4A y apartado «Lliurament» del enunciado). Cuando Oriol tenga su documentación hecha (`git fetch` y lee `origin/docker:docs/documentacion-oriol.md`):
- `docs/memoria-ampliacion.md`: los apartados nuevos que pide el enunciado para la memoria de la Parte 1, juntando el contenido de los dos documentos:
  1. Documentación del plugin (descripción funcional, documentación técnica, guía de instalación y uso).
  2. Anexo de código fuente comentado (las tres funciones clave).
  3. Arquitectura de despliegue: entorno de test, entorno de producción (alta disponibilidad) y buenas prácticas del Dockerfile.
  4. Actualización de la planificación (la tabla de D5).
- `docs/entrega.md`: la respuesta al enunciado, siguiendo su mismo orden (cabecera con nombre y apellidos, grupo y fecha; después Ejercicios 1 a 4). En cada tarea, qué se ha hecho, las capturas y los problemas encontrados, sacado de los dos documentos. Incluye los enlaces al repositorio, a DockerHub y a los vídeos.
- → ACCIÓN TUYA: añadir `docs/memoria-ampliacion.md` a la memoria de la Parte 1, copiar `docs/entrega.md` en la copia del documento del enunciado y entregarla en Google Classroom.

**D9. Revisión final.**
- Comprueba que cada captura citada en el documento existe y viceversa.
- Revisa que `docs/capturas/PENDIENTES.md` esté vacío o avisa de lo que queda.
- Comprueba que no hay ninguna contraseña en el repositorio (`git grep -i -E "pass|token"`).
