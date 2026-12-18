#!/bin/bash
# Paso 0 · Revisa el estado del sitio sin cambiar sus archivos.
source "$(dirname "$0")/comun.sh"
revisar_sitio

titulo "Paso 0 · Revisar"
printf '  Rama: %s\n' "$(git -C "$POS_DOCROOT" branch --show-current)"
printf '  Commit actual: %s\n' "$(git -C "$POS_DOCROOT" log -1 --format='%h %s')"
consultar_github

titulo "Cambios nuevos en GitHub"
nuevos="$(git -C "$POS_DOCROOT" log --oneline "HEAD..$POS_REMOTO/$POS_RAMA")"
if [ -n "$nuevos" ]; then printf '%s\n' "$nuevos"; else ok "Ya está al día."; fi

titulo "Archivos editados a mano"
editados="$(git -C "$POS_DOCROOT" status --porcelain --untracked-files=no)"
if [ -n "$editados" ]; then printf '%s\n' "$editados"; else ok "No hay archivos editados a mano."; fi

if [ -f "$POS_DOCROOT/.env" ]; then
  permisos="$(stat -c %a "$POS_DOCROOT/.env" 2>/dev/null || stat -f %Lp "$POS_DOCROOT/.env")"
  printf '.env: existe (permisos %s)\n' "$permisos"
else
  aviso "Falta el .env"
fi

printf '  PHP %s (Terminal). La web usa la versión configurada en el .htaccess de cPanel.\n' "$("$POS_PHP" -r 'echo PHP_VERSION;')"
printf '  Sitio: HTTP %s\n' "$(http_codigo /)"
