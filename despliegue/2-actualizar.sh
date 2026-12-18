#!/bin/bash
# Paso 2 · Respalda los cambios manuales y avanza hasta el último commit.
source "$(dirname "$0")/comun.sh"
revisar_sitio

titulo "Paso 2 · Actualizar"
consultar_github
destino="$POS_REMOTO/$POS_RAMA"
if [ "$(git -C "$POS_DOCROOT" rev-parse HEAD)" = "$(git -C "$POS_DOCROOT" rev-parse "$destino")" ]; then
  ok "Ya está al día."
  exit 0
fi
git -C "$POS_DOCROOT" merge-base --is-ancestor HEAD "$destino" || \
  falla "El servidor tiene commits propios: no se puede avanzar directo. Consulte con QA antes de actualizar."
if necesita_env "$destino" && [ ! -f "$POS_DOCROOT/.env" ]; then
  falla "Falta el .env: corra primero 1-env.sh"
fi

titulo "Commits que entran"
git -C "$POS_DOCROOT" log --oneline "HEAD..$destino"

editados=()
while IFS= read -r -d '' archivo; do editados+=("$archivo"); done \
  < <(git -C "$POS_DOCROOT" diff --name-only -z HEAD)
titulo "Archivos editados a mano que se reemplazarán (con respaldo)"
if [ "${#editados[@]}" -eq 0 ]; then
  ok "No hay archivos editados a mano."
else
  printf '  %s\n' "${editados[@]}"
fi
confirmar

respaldo="$POS_RESPALDOS/$(date +%Y%m%d-%H%M%S)"
[ ! -e "$respaldo" ] || falla "Ya existe un respaldo con esta hora: vuelva a intentar en un segundo."
mkdir -p -- "$respaldo"
git -C "$POS_DOCROOT" rev-parse HEAD > "$respaldo/commit-anterior"
existentes=()
for archivo in ${editados[@]+"${editados[@]}"}; do
  [ ! -e "$POS_DOCROOT/$archivo" ] || existentes+=("$archivo")
done
if [ "${#existentes[@]}" -gt 0 ]; then
  tar -czf "$respaldo/editados.tar.gz" -C "$POS_DOCROOT" -- "${existentes[@]}"
else
  tar -czf "$respaldo/editados.tar.gz" -T /dev/null
fi
printf '%s\n' "$respaldo" > "$POS_RESPALDOS/ultimo"
ok "Respaldo guardado en $respaldo"

if [ "${#editados[@]}" -gt 0 ]; then git -C "$POS_DOCROOT" checkout -- "${editados[@]}"; fi
if ! git -C "$POS_DOCROOT" merge --ff-only "$destino"; then
  tar -xzf "$respaldo/editados.tar.gz" -C "$POS_DOCROOT"
  rm -f -- "$POS_RESPALDOS/ultimo"
  falla "No se pudo actualizar: el merge falló. El sitio quedó como estaba."
fi

codigo="$(http_codigo /)"
if [ "$codigo" = 200 ]; then
  ok "El sitio respondió 200."
else
  falla "El sitio no respondió 200 (HTTP $codigo). Para volver atrás: bash ~/pos-despliegue/3-volver-atras.sh"
fi
