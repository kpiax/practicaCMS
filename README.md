# cc-sentiment

Práctica AP04 (parte 2) · Coll & Capitán Advocats · Drupal + Ollama

Módulo de Drupal (`cc_sentiment`) que analiza el sentimiento de los comentarios de los clientes con IA local (Ollama) y publica una respuesta automática. Se entrega como imagen Docker propia y se despliega en un entorno de test en ISARD.

## Estructura

| Ruta | Contenido | Responsable |
|---|---|---|
| `CLAUDE.md` | Reglas comunes y contrato para Claude Code | Los dos |
| `roles/` | Instrucciones de cada persona | Los dos |
| `estado/` | Avance y peticiones de cada persona | Cada uno el suyo |
| `herramientas/` | Scripts de captura y preparación de la máquina | Los dos |
| `modules/custom/cc_sentiment/` | Módulo de Drupal | Alex |
| `Dockerfile`, `.dockerignore`, `docker/`, `docker-compose*.yml` | Imagen y despliegue | Oriol |
| `docs/` | Documentación, capturas y evidencias | Cada uno su documento |

## Puesta en marcha (una vez por máquina)

1. Instala los requisitos de las capturas: `sudo herramientas/preparar_maquina.sh`
2. Si el escritorio usa Wayland, cierra la sesión y entra con **Xorg**.
3. Cámbiate a tu rama: `git switch plugin` (Alex) o `git switch docker` (Oriol).
4. Abre una terminal **en el escritorio de ISARD**, entra en la carpeta del repositorio y ejecuta `claude`.
5. Claude Code te preguntará quién eres y continuará por donde lo dejaste.

## Ramas

- `main`: lo integrado y probado. Solo se hace merge cuando lo acuerdan las dos personas.
- `plugin`: trabajo de Alex.
- `docker`: trabajo de Oriol.
