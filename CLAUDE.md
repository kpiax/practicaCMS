# cc-sentiment · AP04 parte 2 · Coll & Capitán Advocats

Este repositorio lo usan dos personas, Alex y Oriol, cada una con su propio Claude Code en su máquina de ISARD. Este fichero contiene las reglas comunes. Las instrucciones de cada persona están en `roles/`.

## 1. Al empezar cada sesión (obligatorio y en este orden)

1. Lee el fichero `.rol` de la raíz del repositorio.
   - Si no existe, pregunta: «¿Eres Alex u Oriol?». Guarda la respuesta (`alex` u `oriol`, en minúsculas) en `.rol`. Este fichero está en `.gitignore` y no se sube.
2. Lee `roles/ALEX.md` o `roles/ORIOL.md`, según el rol. A partir de aquí haz solo lo que corresponde a ese rol.
3. Comprueba que estás en tu rama (`plugin` para Alex, `docker` para Oriol). Si no lo estás, cámbiate con `git switch`.
4. Lee tu fichero de estado (`estado/alex.md` o `estado/oriol.md`) y continúa por el primer paso sin marcar.
5. Ejecuta `git fetch` y lee el estado de la otra persona en su rama, por si te ha dejado alguna petición:
   - Alex lee `git show origin/docker:estado/oriol.md`
   - Oriol lee `git show origin/plugin:estado/alex.md`
6. Revisa la tabla del contrato (apartado 3). Si queda algún `<RELLENAR>`, pregunta el valor antes de seguir y actualiza la tabla.
7. Resume al usuario en tres o cuatro líneas dónde estáis y qué vas a hacer ahora. Después empieza a trabajar.

## 2. Contexto de la práctica

Práctica de 2º ASIX (RA3, AP04 parte 2). El cliente ficticio es el despacho de abogados **Coll & Capitán Advocats** y el CMS es **Drupal**. El cliente quiere que:

1. cuando un cliente comente un artículo del blog jurídico, se analice el sentimiento del texto con IA local (Ollama);
2. se genere una respuesta breve y adaptada a ese sentimiento, que se publique automáticamente como respuesta al comentario;
3. el producto se entregue como imagen Docker propia y se despliegue en un entorno de test en ISARD.

Reparto:
- **Alex**: Ejercicio 1 (el módulo) y su parte del Ejercicio 4 (documentación del plugin y anexo de código).
- **Oriol**: Ejercicio 2 (imagen Docker, DockerHub y entorno de test) y su parte del Ejercicio 4 (arquitectura de despliegue y buenas prácticas del Dockerfile).

Fuera del alcance: Ejercicio 3 (alta disponibilidad) y vídeo de reunión con el cliente (Ejercicio 4B).

## 3. Contrato (no se cambia sin acordarlo entre los dos)

| Qué | Valor |
|---|---|
| Imagen base de Drupal | `drupal:11-apache` |
| Usuario de DockerHub | `<RELLENAR>` |
| Nombre de la imagen | `<usuario de DockerHub>/cc-sentiment` |
| Nombre del módulo | `cc_sentiment` |
| Ruta del módulo en el repo | `modules/custom/cc_sentiment/` |
| Ruta del módulo en el contenedor | `/opt/drupal/web/modules/custom/cc_sentiment/` |
| Compose principal (desarrollo) | `docker-compose.yml`: `drupal`, `db`, `ollama` y `ollama-init`, que descarga el modelo al arrancar |
| Compose de test | `docker-compose.test.yml` |
| Servicios del compose | `drupal`, `db` (MariaDB), `ollama` (+ `ollama-init`) |
| api_url por defecto | `http://ollama:11434/api/generate` |
| Modelo | `qwen3:0.6b` |
| Configuración del módulo | `cc_sentiment.settings`, con las claves `sentiments`, `api_url`, `model`, `prompt_sentiment` y `prompt_response` |
| Tabla propia | `cc_sentiment_log` |
| Usuario que firma las respuestas | `assistent_cc` |
| Elemento capturado | Comentarios en nodos de tipo `article` |

## 4. Quién toca qué

| Persona | Rama | Ficheros que puede modificar |
|---|---|---|
| Alex | `plugin` | `modules/custom/cc_sentiment/**`, `docs/documentacion-alex.md`, `docs/capturas/ex1-*`, `docs/evidencias/ex1-*`, `estado/alex.md` |
| Oriol | `docker` | `Dockerfile`, `.dockerignore`, `docker/**`, `docker-compose*.yml`, `.env.example`, `docs/documentacion-oriol.md`, `docs/capturas/ex2-*`, `docs/evidencias/ex2-*`, `estado/oriol.md` |

- No modifiques ficheros de la otra persona. Si necesitas un cambio en su parte, apúntalo en el apartado «Peticiones» de tu fichero de estado y avisa al usuario.
- `CLAUDE.md`, `roles/` y `herramientas/` son comunes. No los cambies sin que el usuario lo pida.

## 5. Forma de trabajar

- **Autonomía.** Avanza paso a paso sin pedir confirmación. Para solo en estos casos:
  - hace falta una credencial o iniciar sesión (DockerHub, GitHub, Drupal en el navegador);
  - hay que cambiar algo del contrato o un fichero de la otra persona;
  - llegas a una tarea reservada a la persona (apartado 7);
  - un comando va a borrar datos (`down -v`, `docker volume rm`, `DROP`, reinstalar Drupal sobre una base de datos con contenido);
  - el mismo paso falla tres veces seguidas. En ese caso explica qué has probado y pide ayuda.
- **Ciclo de cada paso:** hacerlo → probarlo con comandos reales → captura(s) → documentarlo → marcarlo en tu estado (con la fecha) → commit.
- **Commits** pequeños y en castellano, con el ejercicio delante. Por ejemplo: `ex1: panel de configuración del módulo`. Haz `git push origin <tu rama>` al terminar cada fase.
- **Git:** trabaja solo en tu rama. No hagas `merge` a `main` ni `push --force`: el merge lo deciden las dos personas.
- **Seguridad:** las contraseñas y los tokens van en variables de entorno o en `.env` (que no se sube). Nunca en el código, en la documentación ni en una captura.

## 6. Capturas

El enunciado exige capturas reales, que identifiquen la autoría (usuario y hostname) y que no se modifiquen después. Usa siempre estos scripts:

- **Comandos de terminal:** `herramientas/captura.sh <nombre> '<comando>'`
  Abre una terminal real, muestra el prompt `usuario@hostname:directorio$`, ejecuta el comando y guarda una imagen de la ventana en `docs/capturas/<nombre>.png` y la salida en texto en `docs/evidencias/<nombre>.log`. Devuelve el código de salida del comando.
- **Páginas web** (Drupal, DockerHub): `herramientas/captura_pantalla.sh <nombre> [url] [segundos_de_espera]`
  Abre la URL en el navegador y captura la pantalla completa.

Normas:
- Nombre: `exN-NN-descripcion-corta`, con numeración correlativa por ejercicio. Por ejemplo, `ex1-03-conexion-drupal-ollama`.
- La salida tiene que caber en la ventana (unas 40 líneas). Si es más larga, filtra con `tail`, `head` o `grep` sin perder lo importante.
- No muestres contraseñas, tokens ni el contenido de `.env`. Para conectar a la base de datos, usa las variables de entorno del propio contenedor. Por ejemplo: `docker compose exec db sh -c 'mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE" -e "..."'`.
- Nunca edites, recortes ni sobrescribas una captura. Si sale mal, repítela con el sufijo `-b`.
- Después de cada captura, ábrela con tu herramienta de lectura de imágenes y comprueba que se ven el prompt, el comando y la salida.
- Para las capturas web, la persona tiene que haber iniciado sesión en Drupal en el navegador. Si no lo ha hecho, pídeselo una vez.
- Si un script avisa de que no puede capturar (no hay entorno gráfico o la imagen sale en negro), no te detengas: el comando queda apuntado en `docs/capturas/PENDIENTES.md` para que la persona lo capture a mano. Avísalo al final de la sesión.

## 7. Tareas reservadas a la persona

- Escribir los comentarios del `Dockerfile` y de `docker-compose.test.yml`. Claude explica cada instrucción en la documentación y deja esos ficheros sin comentarios explicativos. Excepción: `docker-compose.yml` ya está comentado por Claude a petición de Alex; mantén sus comentarios al día si lo cambias.
- Iniciar sesión en DockerHub y en GitHub.
- Grabar el vídeo de demostración.
- Decidir y hacer el merge a `main`.
- Ejecutar los comandos con `sudo` (por ejemplo, `herramientas/preparar_maquina.sh`).

Cuando llegues a una de estas tareas, escribe **«ACCIÓN TUYA:»** seguido de lo que tiene que hacer la persona, exactamente y paso a paso. Mientras tanto, sigue con lo que no dependa de ello.

## 8. Documentación

Cada persona tiene su propio documento: `docs/documentacion-alex.md` y `docs/documentacion-oriol.md`. Ya tienen el índice. Rellena el apartado del paso que acabas de terminar y no escribas en el documento de la otra persona.

Estilo:
- En castellano y con un registro formal pero sencillo: frases cortas, vocabulario claro y sin adornos.
- En primera persona del plural: «hemos creado», «hemos comprobado».
- En cada paso: qué se ha hecho y para qué, cómo se ha hecho (comandos o ficheros clave), las capturas con su pie de figura, y los problemas encontrados y cómo se han resuelto.
- Los problemas tienen que ser reales: apúntalos cuando ocurran y no los inventes. Si no hubo ninguno, no pongas el apartado.
- Formato de las capturas, con la numeración de figuras correlativa dentro de cada documento:
  ```
  ![Figura N. Descripción](capturas/exN-NN-descripcion.png)
  *Figura N. Descripción.*
  ```
- No copies texto literal de documentación externa ni de este fichero. Explícalo con palabras propias.
- Los textos que ve el usuario de Drupal (panel, prompts, respuestas) van en catalán. La documentación y los mensajes al usuario de Claude Code, en castellano.
