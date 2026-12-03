# Enunciado · RA3 · Pràctica AP04 Evolutiu i desplegament del CMS (part 2)

Copia del texto del enunciado, para que los dos Claude Code trabajen con el original. La entrega se hace sobre una copia del documento del enunciado en Google Classroom.

**Objectius:** Implanta gestors de continguts seleccionant-los i establint la configuració dels paràmetres.
**Tipus de pràctica:** Activitat pràctica grupal. **Material:** Lliure.

## Lliurament

- S'ha de lliurar una còpia d'aquest document amb les respostes a la tasca corresponent del Google ClassRoom.
- No s'acceptaran lliuraments per mail o fora de plaç.
- Documenta el procés amb captures de pantalla i explica amb les teves paraules què has fet i quins problemes has trobat.
- Les captures han de contenir els elements necessaris per identificar l'autoria i veracitat.
- No es permet alterar posteriorment les captures de pantalla.
- No es permet cap còpia literal de cap font, ni en codi font ni en explicacions.
- El treball pot ser avaluat oralment.

**Nom i cognoms:** Alex Capitán, Oriol Coll · **Grup:** 2ASIXgC · **Data:** 02/12/2026

## 1. Context i objectiu

El client ha aprovat el vostre projecte d'implantació del CMS. No obstant això, abans de posar-lo en producció, us ha comunicat uns nous requeriments que heu d'implementar com a condició per al llançament:

> "Necessitem que el CMS analitzi automàticament el sentiment del contingut que publiquen els nostres usuaris. Volem saber si els textos transmeten alegria, malestar, neutralitat, etc., i que el sistema generi automàticament una resposta contextualitzada que es publiqui dins del CMS. A més, tot ha d'estar desplegat en un entorn de producció robust i en alta disponibilitat."

L'objectiu d'aquesta Part 2 és programar el plugin, empaquetar el producte final en una imatge Docker pròpia, i desplegar-lo en entorns de test i producció amb alta disponibilitat, incloent-hi un servei d'IA local (Ollama).

## 2. Organització i rols

La pràctica es realitzarà en grups de 3 persones. Per facilitar el repartiment de la feina i simular un entorn professional, cada membre haurà d'assumir un rol principal (tot i que la col·laboració transversal és obligatòria així com la rotació de rols):

- **Rol A: Project Manager & Business Analyst.** Responsable de la definició de l'empresa, la memòria del projecte, la planificació, temporalització i presentació executiva.
- **Rol B: SysAdmin & DevOps.** Responsable de l'arquitectura d'infraestructura, desplegament Docker, Alta Disponibilitat (HA), balanceig de càrrega i configuració de servidors.
- **Rol C: CMS Developer & QA.** Responsable de la investigació tècnica del programari, configuració del CMS, entorn de desenvolupament, proves de plugins/temes i documentació tècnica.

## 3. Desenvolupament de la pràctica

### Exercici 1: Programació del Plugin d'Anàlisi de Sentiment (15 punts)

**Objectiu:** Desenvolupar un plugin/mòdul personalitzat per al CMS seleccionat a la Part 1, utilitzant l'entorn de desenvolupament que vau crear.

**Tasca 1 – Captura de contingut**
- El plugin ha de capturar automàticament el moment en què un usuari del CMS afegeix un nou element de text.
- Lliure elecció: Podeu triar quin tipus d'element capturar (ex: un post, un comentari, un missatge de fòrum, un item de catàleg, etc.). Justifiqueu breument per què heu triat aquest element en el context de l'empresa fictícia.
- El plugin ha de desar el text introduït (màxim 500 caràcters) en algun sistema de persistència: una taula pròpia a la base de dades, un fitxer de log, o un mecanisme equivalent.

**Tasca 2 – Paràmetres de configuració del plugin**

El CMS ha de disposar d'un panell de configuració del plugin (dins de l'àrea d'administració del CMS) on es puguin editar els següents paràmetres:

- **Llista de sentiments:** Una llista configurable amb les etiquetes de sentiment (ex: `['alegria', 'malestar', 'neutralitat', 'enuig', 'sorpresa']`).
- **Paràmetres de la API d'IA:** Com a mínim, l'api_url del servei d'IA (que apuntarà a Ollama). Per exemple `http://ollama:11434/api/generate`
- **Paràmetres de la API d'IA:** El model d'IA. Per exemple `qwen3:0.6b`
- **Prompt d'anàlisi de sentiment:** El text del prompt que s'envia a la IA per analitzar el sentiment del missatge. Per exemple:

  ```
  Ets un analista de sentiments expert. Analitza el següent text i classifica'l en UNA de les següents categories de sentiment: {llista_sentiments}
  Text a analitzar: "{text_usuari}"

  Instruccions:
  - Respon NOMÉS amb una de les etiquetes de sentiment de la llista proporcionada
  - No afegeixis cap explicació, puntuació ni text addicional
  - Si el text no té un sentiment clar, classifica'l com a "neutralitat"
  Etiqueta de sentiment:
  ```

- **Prompt de generació de resposta:** El text del prompt que s'envia a la IA per generar la resposta automàtica. Per exemple:

  ```
  Ets un assistent empàtic d'una empresa. Genera una resposta breu i professional al següent missatge d'un usuari.
  Sentiment detectat: {sentiment}
  Missatge de l'usuari: "{text_usuari}"

  Instruccions:
  - La resposta ha de ser màxim 200 caràcters
  - Adapta el to segons el sentiment detectat:
  * Si és "alegria": resposta positiva i agraïda
  * Si és "malestar" o "enuig": resposta empàtica i oferint ajuda
  * Si és "neutralitat": resposta professional i neutra
  * Si és "sorpresa": resposta amable i aclaridora
  - No utilitzis emojis
  - No repeteixis el que ha dit l'usuari
  - Respon directament, sense introduccions com "Gràcies pel teu missatge"
  Resposta:
  ```

Aquests paràmetres han de tenir valors per defecte raonables i adaptats a la realitat i el funcionament de cada projecte i ser editables sense tocar el codi font.

**Tasca 3 – Anàlisi de sentiment amb IA**
- El plugin ha d'agafar el text capturat a la Tasca 1 i la Llista de sentiments de la Tasca 2 i enviar-lo a una API d'IA (Ollama) per analitzar-ne el sentiment.
- La IA ha de retornar una etiqueta de sentiment (una de les configurades a la Tasca 2).
- El plugin ha de desar l'etiqueta de sentiment associada al text original en el mateix sistema de persistència (BBDD, log, etc.).

**Tasca 4 – Generació i publicació de resposta automàtica**
- Un cop obtinguda l'etiqueta de sentiment, el plugin ha d'enviar un segon prompt a la IA per generar una resposta automàtica de màxim 200 caràcters.
- El plugin ha de desar la resposta generada en el mateix sistema de persistència (BBDD, log, etc.).
- Aquesta resposta s'ha de publicar automàticament dins del CMS de manera que sigui visible i llegible des del frontal del CMS (ex: com a comentari automàtic, com a nota adjunta al post, com a missatge de resposta, etc., segons l'element triat a la Tasca 1).

**Lliurament de l'Exercici 1**

Vídeo demostratiu: Gravar un vídeo curt (3-5 minuts) on es mostri el funcionament complet del plugin. No és obligatori que la demostració es faci a l'ISARD:
- Un usuari crea contingut al CMS.
- Es mostra que el text s'ha capturat i desat.
- Es mostra l'etiqueta de sentiment assignada.
- Es mostra la resposta automàtica publicada al CMS.
- Es mostra el panell de configuració del plugin amb els paràmetres editables.

### Exercici 2: Desplegament del Producte Final (11 punts)

**Objectiu:** Empaquetar el CMS amb el plugin integrat com a producte final i desplegar-lo en un entorn de test.

**Tasca 1 – Imatge Docker pròpia**

Crear una imatge Docker personalitzada que inclogui:
- El CMS seleccionat a la Part 1.
- El plugin desenvolupat a l'Exercici 1 preinstal·lat i activat.
- Les dependències necessàries.

Justificar les bones pràctiques aplicades al Dockerfile:
- Ús d'imatges base oficials i lleugeres.
- Minimització de capes.
- Ús de .dockerignore.
- Gestió correcta de permisos i usuaris no-root.
- Variables d'entorn per a configuracions sensibles.
- Etiquetatge de la imatge (tags).

**Tasca 2 – Desplegament de l'entorn de test a ISARD**

Realitzar el desplegament complet de l'entorn de test utilitzant Docker Compose dins d'una màquina virtual a ISARD. L'entorn ha d'incloure tota la infraestructura necessària:
- Contenidor del CMS (amb la vostra imatge personalitzada).
- Contenidor de la Base de Dades (MySQL/MariaDB/PostgreSQL, segons el CMS).
- Contenidor d'Ollama (amb un model de llenguatge lleuger adequat per a anàlisi de sentiment, ex: llama3.2:1b, qwen3:0.6b, gemma2:2b o similar).
- Contenidor de proxy invers (Nginx/Traefik) si escau.
- El docker-compose.yml ha d'estar documentat per un humà i versionat.

**Lliurament de l'Exercici 2**
- Dockerfile comentat per un humà i justificat.
- docker-compose.yml de l'entorn de test.
- Captures de pantalla del desplegament funcionant a ISARD.
- Documentació de les proves funcionals realitzades.

### Exercici 3: Desplegament en Alta Disponibilitat (Multi-Servidor) (4 punts)

**Objectiu:** Implementar l'arquitectura d'alta disponibilitat que vau planificar a la Part 1, ara amb el producte final (CMS + Plugin + Ollama).

**Tasca 1 – Arquitectura distribuïda.** Desplegar l'entorn de producció en diferents servidors/màquines virtuals a ISARD, seguint el disseny que vau documentar a la Part 1. Com a mínim:
- Servidor 1: Base de dades (amb rèplica si és possible).
- Servidors 2 i 3: Instàncies del CMS amb el plugin (utilitzant la vostra imatge Docker).
- Servidor 4 (o compartit): Ollama (servei d'IA).
- Balancejador de càrrega: Nginx, HAProxy o Traefik distribuint trànsit entre les instàncies del CMS.
- Emmagatzematge compartit: Sistema de fitxers compartit (NFS, GlusterFS, o volum Docker compartit) per als fitxers pujats pels usuaris i els fitxers del plugin.

**Tasca 2 – Documentació i proves d'HA**
- Documentar pas a pas el procés de desplegament multi-servidor.
- Realitzar i documentar proves de tolerància a fallades:
  - Aturar una instància del CMS i verificar que el servei continua funcionant.
  - Verificar que el balancejador redistribueix el trànsit.
  - Verificar que les dades persisteixen correctament.

**Lliurament de l'Exercici 3**
- Fitxers de configuració de tots els serveis (Docker Compose, Nginx/HAProxy, NFS, etc.).
- Captures de pantalla de les proves d'alta disponibilitat.
- Diagrama d'arquitectura final.
- Documentació del procediment de desplegament.

### Exercici 4: Presentació Final al Client (10 punts)

**Objectiu:** Tancar el projecte amb una presentació professional que inclogui la demo del plugin i tota la documentació tècnica actualitzada.

**A. Actualització de la Memòria del Projecte.** Afegiu a la memòria de la Part 1 els següents apartats nous:

- **Documentació del Plugin:**
  - Descripció funcional del plugin.
  - Documentació tècnica.
  - Guia d'instal·lació i ús.
- **Annex de Codi Font Comentat:** Incloure el codi font del plugin amb explicacions detallades de les funcions clau:
  - Funció de lectura de paràmetres de configuració: Com el plugin llegeix els paràmetres (llista de sentiments, api_url, prompts) des de la configuració del CMS.
  - Funció de captura de text: Com el plugin intercepta i captura el text introduït per l'usuari (hooks, events, listeners del CMS).
  - Funció d'enviament a l'API d'IA: Com el plugin construeix la petició HTTP, envia el text a Ollama, processa la resposta i extreu l'etiqueta de sentiment i la resposta generada.
- **Documentació de l'Arquitectura de Desplegament:**
  - Entorn de test (Docker Compose a ISARD).
  - Entorn de producció (Alta Disponibilitat multi-servidor).
  - Bones pràctiques aplicades al Dockerfile.
- **Actualització de la Planificació:**
  - Afegir les tasques de la Part 2 al Gantt i a l'eina de seguiment.
  - Actualitzar l'assignació de tasques i la valoració de l'esforç.

**B. Simulació de Reunió amb el Client (Vídeo).** Gravació d'un vídeo d'una reunió amb Google Meet on es presenta la demo de funcionament del producte final al client.
- Contingut obligatori:
  - Demostració en directe del plugin funcionant (creació de contingut → anàlisi de sentiment → resposta automàtica publicada). No és obligatori l'ús de l'ISARD per fer la demo.
  - Explicació de l'arquitectura de desplegament i les proves d'HA.
- Format: Cada persona ha de compartir pantalla i presentar la seva part.
- Temps: Màxim 5 minuts per persona (vídeo total d'uns 15 minuts).

**C. Presentació a Classe.** Presentació i explicació en directe a classe, defensant les decisions tècniques (arquitectura, elecció del model d'IA, implementació del plugin) i de negoci davant el professorat i els companys. Cada membre ha de ser capaç de respondre preguntes sobre totes les parts del projecte.
