#!/bin/bash
# Pruebas de los scripts de despliegue (despliegue/0..3). Las escribió QA; no modificarlas para que pasen.
#
# Arma en una carpeta temporal:
#   - un "GitHub falso" (repo bare) con 3 versiones: v1 (sitio viejo), v2 (necesita .env), v3 (rompe el login);
#   - un "servidor falso" (clon en v1) con class/classconexion.php editado a mano, como producción;
#   - el sitio servido con `php -S` y un router que, como el hosting, niega archivos que empiezan con punto.
#
# Requisitos: MariaDB/MySQL de pruebas con la base y usuario de QA_DB_* (ver abajo).
#   QA_DB_HOST (127.0.0.1) QA_DB_PORT (3407) QA_DB_NAME (qa_despliegue) QA_DB_USER (qa_deploy) QA_DB_PASS (contraseña con caracteres raros)
# Uso:  bash tests/despliegue/pruebas.sh            (todas)
#       bash tests/despliegue/pruebas.sh c06        (solo las que contengan c06)

set -u

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
SCRIPTS="$RAIZ/despliegue"
PHP_BIN="${QA_PHP:-/Applications/XAMPP/xamppfiles/bin/php}"
[ -x "$PHP_BIN" ] || PHP_BIN="$(command -v php)"
DB_HOST="${QA_DB_HOST:-127.0.0.1}"
DB_PORT="${QA_DB_PORT:-3407}"
DB_NAME="${QA_DB_NAME:-qa_despliegue}"
DB_USER="${QA_DB_USER:-qa_deploy}"
CLAVE_POR_DEFECTO='p#a s"$w'"'"'d='   # p#a s"$w'd=  (comillas, $, #, espacio, =)
DB_PASS="${QA_DB_PASS:-$CLAVE_POR_DEFECTO}"
FILTRO="${1:-}"

PASARON=0; FALLARON=0; FALLAS=()
TMP=""; PID_WEB=""

# ---------- utilidades ----------

limpiar() {
  if [ -n "$PID_WEB" ]; then kill "$PID_WEB" 2>/dev/null; wait "$PID_WEB" 2>/dev/null; fi; PID_WEB=""
  [ -n "$TMP" ] && rm -rf "$TMP"; TMP=""
}
trap limpiar EXIT

puerto_libre() { "$PHP_BIN" -r '$s=stream_socket_server("tcp://127.0.0.1:0");echo explode(":",stream_socket_get_name($s,false))[1];'; }

# Escapa un texto para meterlo en un literal PHP entre comillas dobles.
php_dq() { printf '%s' "$1" | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g' -e 's/\$/\\$/g'; }

conexion_vieja() { # host usuario clave base
  cat <<PHP
<?php
include("timezones_class.php");
class Db{
	private \$dbHost     = "$(php_dq "$1")";
    private \$dbUsername = "$(php_dq "$2")";
    private \$dbPassword = "$(php_dq "$3")";
    private \$dbName     = "$(php_dq "$4")";
	protected \$p;
	protected \$dbh;
    public function __construct(){ }
}
?>
PHP
}

commit() { git -C "$TMP/dev" add -A >/dev/null && git -C "$TMP/dev" commit -qm "$1" && git -C "$TMP/dev" push -q origin main 2>/dev/null; }

# Prepara GitHub falso + servidor falso. $1: hasta qué versión publicar en GitHub (1, 2 o 3).
preparar() {
  limpiar
  TMP="$(mktemp -d)"
  export GIT_AUTHOR_NAME=qa GIT_AUTHOR_EMAIL=qa@local GIT_COMMITTER_NAME=qa GIT_COMMITTER_EMAIL=qa@local
  git init -q --bare -b main "$TMP/origin.git"
  git clone -q "$TMP/origin.git" "$TMP/dev" 2>/dev/null
  git -C "$TMP/dev" checkout -q -b main 2>/dev/null || true
  mkdir -p "$TMP/dev/class" "$TMP/dev/fotos"
  echo '<?php echo "v1";' > "$TMP/dev/index.php"
  echo '<?php // zonas horarias' > "$TMP/dev/class/timezones_class.php"
  conexion_vieja localhost root "" pos > "$TMP/dev/class/classconexion.php"
  printf 'fotos/subidas/\n' > "$TMP/dev/.gitignore"
  commit v1
  if [ "${1:-2}" -ge 2 ]; then
    mkdir -p "$TMP/dev/config"
    echo '<?php // lector de .env' > "$TMP/dev/config/env.php"
    printf '<?php\nrequire __DIR__ . "/../config/env.php";\nclass Db{ public function __construct(){ } }\n' > "$TMP/dev/class/classconexion.php"
    echo '<?php echo "v2";' > "$TMP/dev/index.php"
    commit v2
  fi
  if [ "${1:-2}" -ge 3 ]; then
    echo '<?php http_response_code(500); echo "roto";' > "$TMP/dev/index.php"
    commit v3
  fi
  # Servidor: clon en v1 con la conexión editada a mano (credenciales reales) y archivos que solo viven ahí.
  mkdir -p "$TMP/home"
  git clone -q "$TMP/origin.git" "$TMP/home/joker.ribersoft.com" 2>/dev/null
  SITIO="$TMP/home/joker.ribersoft.com"
  git -C "$SITIO" reset -q --hard "$(git -C "$SITIO" rev-list --max-parents=0 HEAD)"
  conexion_vieja "$DB_HOST" "$DB_USER" "$DB_PASS" "$DB_NAME" > "$SITIO/class/classconexion.php"
  mkdir -p "$SITIO/fotos/subidas" && echo foto > "$SITIO/fotos/subidas/producto1.jpg"
  # Web
  cat > "$TMP/router.php" <<'PHP'
<?php
$ruta = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#(^|/)\.#', $ruta) || preg_match('#^/despliegue(/|$)#', $ruta)) { http_response_code(403); echo 'Forbidden'; return true; }
return false;
PHP
  PUERTO="$(puerto_libre)"
  (cd "$SITIO" && exec "$PHP_BIN" -S "127.0.0.1:$PUERTO" "$TMP/router.php" >/dev/null 2>&1) &
  PID_WEB=$!
  URL="http://127.0.0.1:$PUERTO"
  for _ in $(seq 1 40); do curl -s -o /dev/null "$URL/" && break; sleep 0.1; done
}

# Corre un paso. $1 script, $2 lo que se escribe en el teclado. Deja SALIDA y CODIGO.
correr() {
  local entrada="${2:-}"
  SALIDA="$(printf '%s\n' "$entrada" | env -i PATH="$PATH" HOME="$TMP/home" TERM=dumb \
    POS_DOCROOT="$SITIO" POS_URL="$URL" POS_PHP="$PHP_BIN" POS_DB_PORT="$DB_PORT" \
    bash "$SCRIPTS/$1" 2>&1)"
  CODIGO=$?
}

foto_sitio() { # huella de todos los archivos del sitio (sin .git)
  (cd "$SITIO" && find . -path ./.git -prune -o -type f -print | LC_ALL=C sort | while read -r f; do printf '%s ' "$f"; shasum "$f" | cut -d' ' -f1; done)
  stat -f '%Lp' "$SITIO/.env" 2>/dev/null || true
}

cabeza() { git -C "$SITIO" rev-parse HEAD; }
version_web() { curl -s "$URL/"; }
codigo_web() { curl -s -o /dev/null -w '%{http_code}' "$URL/$1"; }

FALLA_ACTUAL=""
afirmar() { # descripción + comando
  local d="$1"; shift
  if ! "$@" >/dev/null 2>&1; then FALLA_ACTUAL="${FALLA_ACTUAL}    ✗ $d"$'\n'; fi
}
contiene() { printf '%s' "$SALIDA" | grep -qF -- "$1"; }
no_contiene() { ! printf '%s' "$SALIDA" | grep -qF -- "$1"; }
sin_clave() { no_contiene "$DB_PASS" && no_contiene "$(php_dq "$DB_PASS")"; }
iguales() { [ "$1" = "$2" ]; }

prueba() { # nombre función
  [ -n "$FILTRO" ] && [[ "$1" != *"$FILTRO"* ]] && return
  FALLA_ACTUAL=""
  if [ ! -d "$SCRIPTS" ]; then FALLA_ACTUAL="    ✗ no existe $SCRIPTS"$'\n'; else "$2"; fi
  if [ -z "$FALLA_ACTUAL" ]; then PASARON=$((PASARON+1)); echo "  ✓ $1"
  else FALLARON=$((FALLARON+1)); echo "  ✗ $1"; printf '%s' "$FALLA_ACTUAL"; FALLAS+=("$1")
    [ -n "${QA_VERBOSE:-}" ] && printf '      salida (código %s):\n%s\n' "${CODIGO:-?}" "$(printf '%s' "${SALIDA:-}" | sed 's/^/      | /')"
  fi
}

crear_env_ok() { correr 1-env.sh "SI"; }

# ---------- criterios ----------

c01() {
  preparar 2
  local antes; antes="$(foto_sitio)"; local h; h="$(cabeza)"
  correr 0-revisar.sh
  afirmar "termina con código 0" iguales "$CODIGO" 0
  afirmar "muestra la rama main" contiene "main"
  afirmar "muestra el commit actual (corto)" contiene "$(git -C "$SITIO" rev-parse --short HEAD)"
  afirmar "lista el commit nuevo v2" contiene "v2"
  afirmar "avisa el archivo editado a mano" contiene "class/classconexion.php"
  afirmar "dice que falta el .env" contiene "Falta el .env"
  afirmar "muestra la versión de PHP" contiene "PHP $("$PHP_BIN" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
  afirmar "muestra el HTTP del sitio (200)" contiene "200"
  afirmar "no cambia archivos del sitio" iguales "$antes" "$(foto_sitio)"
  afirmar "no mueve el commit" iguales "$h" "$(cabeza)"
  afirmar "no muestra la contraseña" sin_clave
}

c01b_env_presente() {
  preparar 2; crear_env_ok
  correr 0-revisar.sh
  afirmar "dice que el .env existe" contiene ".env: existe"
  afirmar "no muestra la contraseña del .env" sin_clave
}

c02() {
  preparar 2
  git -C "$SITIO" remote set-url origin "$TMP/no-existe.git"
  local antes; antes="$(foto_sitio)"
  correr 0-revisar.sh
  afirmar "termina con error" test "$CODIGO" -ne 0
  afirmar "dice que no pudo consultar GitHub" contiene "No se pudo consultar GitHub"
  afirmar "no cambia archivos" iguales "$antes" "$(foto_sitio)"
}

c03() {
  preparar 2
  correr 1-env.sh "SI"
  afirmar "termina con código 0" iguales "$CODIGO" 0
  afirmar "crea el .env" test -f "$SITIO/.env"
  afirmar "permisos 600" iguales "$(stat -f '%Lp' "$SITIO/.env" 2>/dev/null)" 600
  afirmar "APP_ENV=production" grep -qx 'APP_ENV=production' "$SITIO/.env"
  afirmar "APP_TZ=America/La_Paz" grep -qx 'APP_TZ=America/La_Paz' "$SITIO/.env"
  afirmar "muestra host, usuario y base" contiene "$DB_USER"
  afirmar "no muestra la contraseña" sin_clave
  # La contraseña debe leerse igual con el lector real del POS (config/env.php de la rama).
  local leida
  leida="$("$PHP_BIN" -r 'require $argv[1]; $v = pos_env_parse(file_get_contents($argv[2])); echo $v["DB_PASS"] ?? "", "|", $v["DB_HOST"] ?? "", "|", $v["DB_PORT"] ?? "", "|", $v["DB_NAME"] ?? "", "|", $v["DB_USER"] ?? "";' "$RAIZ/config/env.php" "$SITIO/.env" 2>/dev/null)"
  afirmar "el lector del POS lee los mismos datos" iguales "$leida" "$DB_PASS|$DB_HOST|$DB_PORT|$DB_NAME|$DB_USER"
}

c03b_cancelar() {
  preparar 2
  correr 1-env.sh "no"
  afirmar "dice Cancelado" contiene "Cancelado: no se cambió nada."
  afirmar "no crea .env" test ! -e "$SITIO/.env"
}

c04() {
  preparar 2
  conexion_vieja "$DB_HOST" "$DB_USER" "clave-equivocada" "$DB_NAME" > "$SITIO/class/classconexion.php"
  correr 1-env.sh "SI"
  afirmar "termina con error" test "$CODIGO" -ne 0
  afirmar "dice que no pudo conectar" contiene "No se pudo conectar"
  afirmar "no queda .env" test ! -e "$SITIO/.env"
  afirmar "no quedan temporales .env*" test -z "$(ls -A "$SITIO" | grep '^\.env')"
  afirmar "no muestra la contraseña" no_contiene "clave-equivocada"
}

c04b_env_visible_web() {
  preparar 2
  # Router que NO protege los archivos con punto: el .env quedaría público.
  printf '<?php return false;\n' > "$TMP/router.php"
  correr 1-env.sh "SI"
  afirmar "termina con error" test "$CODIGO" -ne 0
  afirmar "avisa que quedaría visible" contiene "visible desde la web"
  afirmar "borra el .env" test ! -e "$SITIO/.env"
}

c05() {
  preparar 2
  printf 'APP_ENV=production\nDB_PASS="otra"\n' > "$SITIO/.env"; chmod 600 "$SITIO/.env"
  local antes; antes="$(shasum "$SITIO/.env")"
  correr 1-env.sh "SI"
  afirmar "termina con código 0" iguales "$CODIGO" 0
  afirmar "dice que ya existe" contiene "ya existe"
  afirmar "no toca el .env" iguales "$antes" "$(shasum "$SITIO/.env")"
}

c06() {
  preparar 2; crear_env_ok
  local h; h="$(cabeza)"
  correr 2-actualizar.sh "SI"
  afirmar "termina con código 0" iguales "$CODIGO" 0
  afirmar "lista el commit v2 antes de confirmar" contiene "v2"
  afirmar "el sitio queda en v2" iguales "$(version_web)" "v2"
  afirmar "HEAD = origin/main" iguales "$(cabeza)" "$(git -C "$TMP/origin.git" rev-parse main)"
  afirmar "guarda el commit anterior" grep -rqs "$h" "$TMP/home/pos-respaldos"
  afirmar "respalda la conexión editada (.tar.gz)" sh -c "tar -tzf '$TMP/home/pos-respaldos'/*/editados.tar.gz | grep -qx class/classconexion.php"
  afirmar "dice que respondió 200" contiene "200"
  afirmar "no toca archivos fuera de git (fotos)" test -f "$SITIO/fotos/subidas/producto1.jpg"
  afirmar "no toca el .env" grep -qx 'APP_ENV=production' "$SITIO/.env"
  afirmar "no muestra la contraseña" sin_clave
}

c06b_al_dia() {
  preparar 1; crear_env_ok
  git -C "$SITIO" checkout -q -- class/classconexion.php
  correr 2-actualizar.sh "SI"
  afirmar "termina con código 0" iguales "$CODIGO" 0
  afirmar "dice que ya está al día" contiene "Ya está al día"
}

c06c_sin_editados() {
  # Segundo despliegue típico: ya no hay archivos editados a mano.
  preparar 2; crear_env_ok
  git -C "$SITIO" checkout -q -- class/classconexion.php
  correr 2-actualizar.sh "SI"
  afirmar "termina con código 0" iguales "$CODIGO" 0
  afirmar "el sitio queda en v2" iguales "$(version_web)" "v2"
}

c09b_merge_falla() {
  # Un archivo suelto en el servidor choca con uno que trae el commit: el merge falla.
  preparar 2; crear_env_ok
  mkdir -p "$SITIO/config" && echo '<?php // copia suelta' > "$SITIO/config/env.php"
  local h; h="$(cabeza)"; local conexion; conexion="$(shasum < "$SITIO/class/classconexion.php")"
  correr 2-actualizar.sh "SI"
  afirmar "termina con error" test "$CODIGO" -ne 0
  afirmar "no mueve el commit" iguales "$h" "$(cabeza)"
  afirmar "deja la conexión editada como estaba (sitio sigue andando)" iguales "$conexion" "$(shasum < "$SITIO/class/classconexion.php")"
  afirmar "el sitio sigue en v1" iguales "$(version_web)" "v1"
}

c07() {
  preparar 2
  local antes; antes="$(foto_sitio)"; local h; h="$(cabeza)"
  correr 2-actualizar.sh "SI"
  afirmar "termina con error" test "$CODIGO" -ne 0
  afirmar "dice que falta el .env" contiene "Falta el .env"
  afirmar "no mueve el commit" iguales "$h" "$(cabeza)"
  afirmar "no cambia archivos" iguales "$antes" "$(foto_sitio)"
}

c08() {
  preparar 2; crear_env_ok
  local antes; antes="$(foto_sitio)"; local h; h="$(cabeza)"
  correr 2-actualizar.sh "si"
  afirmar "dice Cancelado" contiene "Cancelado: no se cambió nada."
  afirmar "no mueve el commit" iguales "$h" "$(cabeza)"
  afirmar "no cambia archivos" iguales "$antes" "$(foto_sitio)"
}

c09() {
  preparar 2; crear_env_ok
  # El servidor tiene un commit propio que no está en GitHub.
  echo extra > "$SITIO/extra.txt"
  git -C "$SITIO" -c user.name=srv -c user.email=srv@x add extra.txt
  git -C "$SITIO" -c user.name=srv -c user.email=srv@x commit -qm "cambio en servidor"
  local antes; antes="$(foto_sitio)"; local h; h="$(cabeza)"
  correr 2-actualizar.sh "SI"
  afirmar "termina con error" test "$CODIGO" -ne 0
  afirmar "dice que no se puede avanzar directo" contiene "no se puede avanzar directo"
  afirmar "no mueve el commit" iguales "$h" "$(cabeza)"
  afirmar "no cambia archivos (conexión editada intacta)" iguales "$antes" "$(foto_sitio)"
}

c10() {
  preparar 3; crear_env_ok
  correr 2-actualizar.sh "SI"
  afirmar "termina con error" test "$CODIGO" -ne 0
  afirmar "avisa que no respondió 200" contiene "no respondió 200"
  afirmar "muestra el comando para volver atrás" contiene "3-volver-atras.sh"
}

c11() {
  preparar 3; crear_env_ok
  local h; h="$(cabeza)"; local conexion; conexion="$(shasum < "$SITIO/class/classconexion.php")"
  correr 2-actualizar.sh "SI"
  afirmar "antes de volver, el despliegue sí avanzó" test "$h" != "$(cabeza)"
  correr 3-volver-atras.sh "SI"
  afirmar "termina con código 0" iguales "$CODIGO" 0
  afirmar "vuelve al commit anterior" iguales "$h" "$(cabeza)"
  afirmar "restaura la conexión editada a mano" iguales "$conexion" "$(shasum < "$SITIO/class/classconexion.php")"
  afirmar "el sitio vuelve a v1 y responde" iguales "$(version_web)" "v1"
  afirmar "no toca fotos" test -f "$SITIO/fotos/subidas/producto1.jpg"
  afirmar "no muestra la contraseña" sin_clave
}

c11b_cancelar() {
  preparar 3; crear_env_ok
  local h0; h0="$(cabeza)"
  correr 2-actualizar.sh "SI"
  local h; h="$(cabeza)"
  afirmar "antes de volver, el despliegue sí avanzó" test "$h0" != "$h"
  correr 3-volver-atras.sh "no"
  afirmar "dice Cancelado" contiene "Cancelado: no se cambió nada."
  afirmar "no mueve el commit" iguales "$h" "$(cabeza)"
}

c11c_sin_despliegue() {
  preparar 2
  local h; h="$(cabeza)"
  correr 3-volver-atras.sh "SI"
  afirmar "dice que no hay despliegue para deshacer" contiene "No hay un despliegue guardado"
  afirmar "no mueve el commit" iguales "$h" "$(cabeza)"
}

c12() {
  afirmar "el .htaccess bloquea despliegue/" grep -Eq 'RewriteRule .*despliegue' "$RAIZ/.htaccess"
  afirmar "existe LEEME.txt" test -f "$SCRIPTS/LEEME.txt"
  for s in 0-revisar.sh 1-env.sh 2-actualizar.sh 3-volver-atras.sh comun.sh; do
    afirmar "existe $s" test -f "$SCRIPTS/$s"
    afirmar "$s sin errores de sintaxis" bash -n "$SCRIPTS/$s"
  done
  # La contraseña nunca va en la línea de comandos (se vería en `ps`).
  afirmar "no pasa la contraseña como argumento de mysql" clave_no_en_argumentos
}

clave_no_en_argumentos() {
  ! grep -nE '(mysql|mariadb)[^|;]*(--password|-p[^ ]*\$)' "$SCRIPTS"/*.sh
}

# ---------- c13: hosting sin /dev/fd (CloudLinux/CageFS) ----------
# En producción `< <(...)` falló con "/dev/fd/62: No such file or directory" y la lista de
# editados quedó vacía en silencio. En macOS /dev/fd existe, así que se cubre con:
#   - una prueba estática (ningún script usa sustitución de procesos);
#   - un git falso que falla al listar editados: el script debe detenerse, no seguir con lista vacía.

GIT_REAL="$(command -v git)"

# Como correr(), pero con un PATH adelante (git falso) y un TMPDIR propio para ver los temporales.
correr_qa() { # $1 script, $2 teclado, $3 carpeta extra del PATH (opcional)
  local entrada="${2:-}" extra="${3:-}"
  mkdir -p "$TMP/tmpqa"
  SALIDA="$(printf '%s\n' "$entrada" | env -i PATH="${extra:+$extra:}$PATH" HOME="$TMP/home" TERM=dumb TMPDIR="$TMP/tmpqa" \
    POS_DOCROOT="$SITIO" POS_URL="$URL" POS_PHP="$PHP_BIN" POS_DB_PORT="$DB_PORT" \
    bash "$SCRIPTS/$1" 2>&1)"
  CODIGO=$?
}

git_que_falla_al_listar() { # crea $TMP/gitfalso/git: falla solo en `diff --name-only`
  mkdir -p "$TMP/gitfalso"
  cat > "$TMP/gitfalso/git" <<SH
#!/bin/bash
for a in "\$@"; do [ "\$a" = "--name-only" ] && { echo "fatal: simulado" >&2; exit 1; }; done
exec "$GIT_REAL" "\$@"
SH
  chmod +x "$TMP/gitfalso/git"
}

sin_temporales() { [ -z "$(ls -A "$TMP/tmpqa" 2>/dev/null)" ]; }

sin_sustitucion_de_procesos() {
  ! grep -nE '<\(|>\(' "$SCRIPTS"/*.sh
}

c13() {
  afirmar "ningún script usa <(...) ni >(...) (no hay /dev/fd en el hosting)" sin_sustitucion_de_procesos
}

c13b_actualizar_listar_falla() {
  preparar 2; crear_env_ok; git_que_falla_al_listar
  local antes; antes="$(foto_sitio)"; local h; h="$(cabeza)"
  correr_qa 2-actualizar.sh "SI" "$TMP/gitfalso"
  afirmar "termina con error" test "$CODIGO" -ne 0
  afirmar "dice que no pudo listar los editados" contiene "No se pudo listar los archivos editados"
  afirmar "no dice que no hay editados" no_contiene "No hay archivos editados a mano"
  afirmar "se detiene antes de pedir SI" no_contiene "Escriba SI"
  afirmar "no crea respaldo" test ! -e "$TMP/home/pos-respaldos/ultimo"
  afirmar "no mueve el commit" iguales "$h" "$(cabeza)"
  afirmar "no cambia archivos" iguales "$antes" "$(foto_sitio)"
  afirmar "no deja temporales" sin_temporales
}

c13c_volver_listar_falla() {
  preparar 3; crear_env_ok
  correr 2-actualizar.sh "SI"
  local h; h="$(cabeza)"; git_que_falla_al_listar
  correr_qa 3-volver-atras.sh "SI" "$TMP/gitfalso"
  afirmar "termina con error" test "$CODIGO" -ne 0
  afirmar "dice que no pudo listar los editados" contiene "No se pudo listar los archivos editados"
  afirmar "se detiene antes de pedir SI" no_contiene "Escriba SI"
  afirmar "no mueve el commit" iguales "$h" "$(cabeza)"
  afirmar "el despliegue sigue disponible para deshacer" test -f "$TMP/home/pos-respaldos/ultimo"
  afirmar "no deja temporales" sin_temporales
}

c13d_temporales_se_borran() {
  preparar 2; crear_env_ok
  correr_qa 2-actualizar.sh "SI"
  afirmar "termina con código 0" iguales "$CODIGO" 0
  afirmar "respalda la conexión editada (.tar.gz)" sh -c "tar -tzf '$TMP/home/pos-respaldos'/*/editados.tar.gz | grep -qx class/classconexion.php"
  afirmar "no deja temporales" sin_temporales
}

# ---------- ejecución ----------

echo "Pruebas de despliegue (scripts en $SCRIPTS)"
prueba "c01 revisar: muestra estado sin cambiar nada" c01
prueba "c01b revisar: .env presente sin mostrarlo" c01b_env_presente
prueba "c02 revisar: GitHub no responde" c02
prueba "c03 env: crea .env 600 que el POS lee igual" c03
prueba "c03b env: cancelar no crea nada" c03b_cancelar
prueba "c04 env: conexión falla, no queda .env" c04
prueba "c04b env: si el .env queda visible en la web, lo borra" c04b_env_visible_web
prueba "c05 env: .env existente no se toca" c05
prueba "c06 actualizar: respalda, avanza y verifica" c06
prueba "c06b actualizar: ya al día" c06b_al_dia
prueba "c06c actualizar: sin archivos editados (bash viejo, arreglo vacío)" c06c_sin_editados
prueba "c07 actualizar: sin .env se niega" c07
prueba "c08 actualizar: cancelar no cambia nada" c08
prueba "c09 actualizar: no fast-forward se detiene" c09
prueba "c09b actualizar: si el merge falla, el sitio queda como estaba" c09b_merge_falla
prueba "c10 actualizar: login no 200 avisa" c10
prueba "c11 volver atrás: commit + conexión editada" c11
prueba "c11b volver atrás: cancelar" c11b_cancelar
prueba "c11c volver atrás: sin despliegue guardado" c11c_sin_despliegue
prueba "c12 seguridad: htaccess, archivos, sin clave en argumentos" c12
prueba "c13 hosting sin /dev/fd: sin sustitución de procesos" c13
prueba "c13b actualizar: si listar editados falla, se detiene" c13b_actualizar_listar_falla
prueba "c13c volver atrás: si listar editados falla, se detiene" c13c_volver_listar_falla
prueba "c13d actualizar: no deja temporales" c13d_temporales_se_borran

echo
echo "Resultado: $PASARON pasaron, $FALLARON fallaron"
[ "$FALLARON" -eq 0 ]
