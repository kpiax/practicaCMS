# cc-sentiment

Práctica AP04 (parte 2) · Coll & Capitán Advocats · Drupal + Ollama

Módulo de Drupal (`cc_sentiment`) que analiza el sentimiento de los comentarios de los clientes con IA local (Ollama) y publica una respuesta automática. Se entrega como imagen Docker propia y se despliega en un entorno de test en ISARD y en un entorno de producción en alta disponibilidad (varios servidores).

## Estructura

| Ruta | Contenido | Responsable |
|---|---|---|
| `CLAUDE.md` | Reglas comunes y contrato para Claude Code | Los dos |
| `roles/` | Instrucciones de cada persona | Los dos |
| `estado/` | Avance y peticiones de cada persona | Cada uno el suyo |
| `herramientas/` | Scripts de captura y preparación de la máquina | Los dos |
| `modules/custom/cc_sentiment/` | Módulo de Drupal | Alex |
| `docker-compose.yml` | Entorno para levantar Drupal, MariaDB y Ollama | Los dos |
| `Dockerfile`, `.dockerignore`, `docker/` | Imagen propia (Ej. 2) | Oriol |
| `despliegue/test/` | Entorno de test en ISARD (Ej. 2) | Oriol |
| `despliegue/produccion/` | Alta disponibilidad multi-servidor (Ej. 3) | Oriol |
| `docs/` | Documentación, capturas y evidencias; al final, `memoria-ampliacion.md` y `entrega.md` | Cada uno su documento; Alex junta la entrega |

## Puesta en marcha (una vez por máquina)

1. Instala los requisitos de las capturas: `sudo herramientas/preparar_maquina.sh`
2. Si el escritorio usa Wayland, cierra la sesión y entra con **Xorg**.
3. Cámbiate a tu rama: `git switch plugin` (Alex) o `git switch docker` (Oriol).
4. Abre una terminal **en el escritorio de ISARD**, entra en la carpeta del repositorio y ejecuta `claude`.
5. Claude Code te preguntará quién eres y continuará por donde lo dejaste.

Oriol: antes de empezar, tu Claude te pedirá crear tres máquinas más en ISARD para el Ejercicio 3 (Paso 0 de `roles/ORIOL.md`).

## Cambios del 2026-12-02

- `docker-compose.yml` es el único compose para levantar Drupal, MariaDB y Ollama (sustituye a `docker-compose.dev.yml` y `docker-compose.yml.env.md`). Las contraseñas van en `.env`, que Claude crea a partir de `.env.example` con contraseñas aleatorias.
- Antes de levantarlo, el puerto 8080 tiene que estar libre: se para (sin borrarlo) lo que lo esté usando.
- El `Dockerfile` y los compose van sin comentarios: se explican en texto en la documentación.
- Se hace el enunciado completo, también el Ejercicio 3 (alta disponibilidad, Oriol) y el vídeo de la reunión con el cliente (los dos). Alex asume el rol de Project Manager (memoria, planificación y entrega).
- Ficheros de despliegue en `despliegue/test/` y `despliegue/produccion/`.
- Las capturas web muestran `usuario@hostname` y la fecha.
- Los dos Claude escriben y documentan igual (apartado 8 de `CLAUDE.md`); cada uno hace sus ejercicios y al final Alex junta todo en el documento de entrega.
- Oriol recibe el plugin con `git merge origin/plugin`, sin esperar al merge a `main`.
- El detalle está en el apartado 0 de `CLAUDE.md`.

## Ramas

- `main`: lo integrado y probado. Solo se hace merge cuando lo acuerdan las dos personas.
- `plugin`: trabajo de Alex.
- `docker`: trabajo de Oriol.
