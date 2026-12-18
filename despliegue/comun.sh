#!/bin/bash
# Funciones comunes para los pasos de despliegue en la Terminal de cPanel.
set -euo pipefail

POS_DOCROOT="${POS_DOCROOT:-$HOME/joker.ribersoft.com}"
POS_URL="${POS_URL:-https://joker.ribersoft.com}"
POS_RAMA="${POS_RAMA:-main}"
POS_REMOTO="${POS_REMOTO:-origin}"
POS_PHP="${POS_PHP:-php}"
POS_DB_PORT="${POS_DB_PORT:-3306}"
POS_RESPALDOS="${POS_RESPALDOS:-$HOME/pos-respaldos}"

titulo() { printf '\n\033[1m== %s ==\033[0m\n' "$1"; }
ok()     { printf '  \033[32m✓\033[0m %s\n' "$1"; }
aviso()  { printf '  \033[33m!\033[0m %s\n' "$1"; }
falla()  { printf '  \033[31m✗ %s\033[0m\n' "$1" >&2; exit 1; }

listar_editados() {
  local archivo
  # El trap necesita la ruta global si el script termina por un error.
  temporal_editados="$(mktemp)" || falla "No se pudo crear el temporal: no se cambió nada."
  trap 'rm -f -- "$temporal_editados"' EXIT
  git -C "$POS_DOCROOT" diff --name-only -z HEAD > "$temporal_editados" || \
    falla "No se pudo listar los archivos editados: no se cambió nada."
  editados=()
  while IFS= read -r -d '' archivo; do
    editados+=("$archivo")
  done < "$temporal_editados"
  rm -f -- "$temporal_editados"
  trap - EXIT
}

confirmar() {
  local respuesta
  printf '\n¿Continuar? Escriba SI (en mayúsculas): '
  read -r respuesta || respuesta=""
  [ "$respuesta" = "SI" ] || { echo "Cancelado: no se cambió nada."; exit 0; }
}

http_codigo() {
  local codigo
  codigo="$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "${POS_URL%/}$1" || true)"
  printf '%s' "${codigo:-000}"
}

necesita_env() {
  git -C "$POS_DOCROOT" cat-file -e "$1:config/env.php" 2>/dev/null
}

revisar_sitio() {
  [ -d "$POS_DOCROOT/.git" ] || falla "No encuentro la copia de git del sitio en $POS_DOCROOT."
}

consultar_github() {
  git -C "$POS_DOCROOT" fetch "$POS_REMOTO" "$POS_RAMA" >/dev/null 2>&1 || falla "No se pudo consultar GitHub: revise la conexión y el remoto $POS_REMOTO."
}
