# Encargo para Codex · Spec 001 paso 2: scripts de despliegue por pasos (cPanel)

## Dónde trabajas

- Carpeta: `/Applications/XAMPP/xamppfiles/htdocs/pos`, rama `chore/fase-0-cimientos`.
- Lee `AGENTS.md` y `specs/001-fase0-cimientos/spec.md` (sección "Nota de despliegue").
- **Modelo a seguir (estilo y tono):** `/Users/daniel/Documents/RB-union/despliegue-hosting/rb-despliegue/pasos/comun.sh` y `3-portal.sh`. Mismo formato: `titulo`, `ok`, `aviso`, `falla`, `confirmar` (pide escribir `SI` en mayúsculas; si no, imprime `Cancelado: no se cambió nada.` y sale con 0). Mensajes en español, claros para el dueño (no es programador).

## Contexto de producción (verificado)

- Hosting cPanel (CloudLinux), bash, git, curl y `php` CLI disponibles en la Terminal de cPanel. Sin `jq`. PHP web 8.0.
- El sitio `~/joker.ribersoft.com` **ya es una copia de trabajo de git** (clon de GitHub, rama `main`).
- `class/classconexion.php` está **editado a mano** en el servidor con las credenciales reales (formato viejo: propiedades `private $dbHost / $dbUsername / $dbPassword / $dbName` y un `include("timezones_class.php")`). La spec 001 cambia ese archivo para leer `.env`, así que hoy un `git pull` se negaría.
- El hosting ya niega por web los archivos que empiezan con punto (`/.env` → 403).
- Los scripts se ejecutan desde una copia **fuera del sitio** (`~/pos-despliegue/`), para que un `git` sobre el sitio no reescriba el script que está corriendo. Ver LEEME.

## Pruebas que ya existen y hoy fallan

`tests/despliegue/pruebas.sh` (18 pruebas, c01..c12). Léelas enteras: fijan los textos exactos que buscan. Arma un GitHub falso, un servidor falso y el sitio con `php -S`.
No las modifiques. QA las corre (necesitan una MariaDB de pruebas que tú no tienes); tú corre al menos `bash -n` y `c12`.

## Qué construir (carpeta nueva `despliegue/`)

Variables (con defecto) en `comun.sh`, todas sobrescribibles por entorno — las pruebas las usan:

| Variable | Defecto |
|---|---|
| `POS_DOCROOT` | `$HOME/joker.ribersoft.com` |
| `POS_URL` | `https://joker.ribersoft.com` |
| `POS_RAMA` | `main` |
| `POS_REMOTO` | `origin` |
| `POS_PHP` | `php` |
| `POS_DB_PORT` | `3306` (puerto si la conexión vieja no lo trae) |
| `POS_RESPALDOS` | `$HOME/pos-respaldos` |

`set -euo pipefail`. Todas las órdenes git con `git -C "$POS_DOCROOT"`.

1. **`comun.sh`**: lo anterior + funciones `titulo ok aviso falla confirmar`, `http_codigo <ruta>` (curl `-s -o /dev/null -w '%{http_code}' --max-time 20`, devuelve `000` si falla), `necesita_env <commit>` (verdadero si ese commit contiene `config/env.php`).

2. **`0-revisar.sh`** — SOLO LECTURA de archivos del sitio (`git fetch` está permitido: solo toca `.git`).
   - Rama actual y commit corto + mensaje.
   - `git fetch "$POS_REMOTO" "$POS_RAMA"`; si falla: `falla "No se pudo consultar GitHub: …"` (código ≠ 0).
   - Commits nuevos: `git log --oneline HEAD..$POS_REMOTO/$POS_RAMA` (o "Ya está al día").
   - Archivos editados a mano: `git status --porcelain --untracked-files=no` (lista).
   - `.env`: imprime exactamente `.env: existe (permisos NNN)` o `Falta el .env`. **Nunca su contenido.**
   - `PHP X.Y.Z` (de `"$POS_PHP" -r 'echo PHP_VERSION;'`) y la nota de que la web usa la versión del `.htaccess` de cPanel.
   - `Sitio: HTTP NNN` de `$POS_URL/`.

3. **`1-env.sh`** — crea `$POS_DOCROOT/.env`.
   - Si ya existe: `ok ".env ya existe: no se toca."` y sale con 0.
   - Lee las credenciales del `class/classconexion.php` actual del sitio **con PHP, no con regex**: `require` del archivo (desde su carpeta, por el `include` relativo), `ReflectionClass('Db')->newInstanceWithoutConstructor()` y leer las propiedades privadas. Si el archivo no tiene esas propiedades (ya es el formato nuevo), pedirlas por teclado (`read -r`; la contraseña con `read -rs`).
   - Muestra host, puerto, base y usuario. **Jamás la contraseña.** `confirmar`.
   - Pasa los datos de bash a PHP **por variables de entorno** (nunca como argumentos: se verían en `ps`).
   - Prueba la conexión con PDO (`mysql:host=…;port=…;dbname=…`). Si falla: `falla "No se pudo conectar a la base: <mensaje de PDO sin la contraseña>"` y no deja ningún archivo `.env*`.
   - Escribe con `umask 077` en un temporal dentro del sitio y `mv` a `.env` (permisos finales 600). Contenido, en este orden: `APP_ENV=production`, `APP_TZ=America/La_Paz`, `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `LOG_DIR=<docroot>/logs`. **Cada valor de DB_* entre comillas dobles**: `config/env.php` solo quita las comillas de los extremos, así la contraseña se conserva exacta aunque tenga `#`, espacios, `$`, `'`, `"` o `=`. (Rechaza valores con salto de línea.) El orden de escritura lo genera PHP, no `echo` de bash, para no interpretar la contraseña.
   - Verifica que `$POS_URL/.env` dé 403 o 404. Si da otro código: borra el `.env` y `falla "El .env quedaría visible desde la web (HTTP NNN): se borró."`.

4. **`2-actualizar.sh`**
   1. `git fetch`; si no hay commits nuevos: `ok "Ya está al día."` y sale con 0.
   2. Si `HEAD` no es ancestro de `$POS_REMOTO/$POS_RAMA` (`git merge-base --is-ancestor`): `falla "El servidor tiene commits propios: no se puede avanzar directo. …"` **sin tocar nada**.
   3. Si `necesita_env` del destino y no hay `.env`: `falla "Falta el .env: corra primero 1-env.sh"` sin tocar nada.
   4. Muestra los commits que entran y los archivos editados a mano que se van a reemplazar (con su respaldo). `confirmar`.
   5. Respaldo en `$POS_RESPALDOS/AAAAMMDD-HHMMSS/`: `commit-anterior` (hash completo), `editados.tar.gz` con los archivos editados a mano (relativos al sitio; puede ir vacío) y además un archivo `$POS_RESPALDOS/ultimo` con la ruta de esa carpeta.
   6. `git checkout -- <editados>` y `git merge --ff-only "$POS_REMOTO/$POS_RAMA"`. Nunca `reset --hard` aquí, nunca `clean`: los archivos fuera de git (fotos, logs, `.env`) no se tocan.
   7. `http_codigo /`: si es 200 → `ok "El sitio respondió 200."`; si no → mensaje en rojo con `no respondió 200` y la orden exacta `bash ~/pos-despliegue/3-volver-atras.sh`, y sale con código ≠ 0.

5. **`3-volver-atras.sh`**
   - Sin `$POS_RESPALDOS/ultimo` válido: `aviso "No hay un despliegue guardado para deshacer."` y sale con 0.
   - Muestra a qué commit vuelve. `confirmar`.
   - Si hay archivos editados a mano desde el despliegue, los respalda antes (otro tar en la misma carpeta).
   - `git reset --hard <commit-anterior>` y extrae `editados.tar.gz` sobre el sitio (restaura la conexión editada).
   - Marca ese respaldo como usado (renombra `ultimo` a `ultimo.usado`) para no deshacer dos veces.
   - `http_codigo /` e informa.

6. **`LEEME.txt`** (estilo del de rb-despliegue): qué hace cada paso, el orden para la spec 001 (0 → 1 → 2, probar; si falla, 3), y cómo traer los scripts **sin tocar el sitio**:
   ```
   cd ~/joker.ribersoft.com && git fetch origin main
   rm -rf ~/pos-despliegue && mkdir ~/pos-despliegue && git archive origin/main despliegue | tar x -C ~/pos-despliegue --strip-components=1
   bash ~/pos-despliegue/0-revisar.sh
   ```
   Repetir esas dos primeras líneas antes de cada despliegue para tener los scripts al día.

7. **`.htaccess`**: agregar `despliegue` a la lista de carpetas de la regla `RewriteRule (^|/)(logs|tests|specs|docs|vendor)(/|$)`. No cambiar nada más.

## Límites

- Solo `despliegue/` y esa línea del `.htaccess`. No tocar `tests/`, `class/`, `config/`.
- Bash compatible con 4.2 (CloudLinux). Sin `jq`, sin dependencias nuevas.
- Nunca imprimir ni pasar por argumento la contraseña.
- Sin commit ni push.

## Cómo comprobar

```sh
for f in despliegue/*.sh; do bash -n "$f" || echo "FALLA $f"; done
bash tests/despliegue/pruebas.sh c12
```
QA corre la suite completa con la base de pruebas.

## Qué entregar

Resumen corto: archivos creados, salida de los comandos, dónde se resuelve cada criterio (c01..c12) y decisiones propias.
