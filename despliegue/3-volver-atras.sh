#!/bin/bash
# Paso 3 · Vuelve al commit anterior y restaura los archivos editados a mano.
source "$(dirname "$0")/comun.sh"
revisar_sitio

titulo "Paso 3 · Volver atrás"
if [ ! -f "$POS_RESPALDOS/ultimo" ]; then
  aviso "No hay un despliegue guardado para deshacer."
  exit 0
fi
IFS= read -r respaldo < "$POS_RESPALDOS/ultimo" || true
if [ -z "${respaldo:-}" ] || [ ! -f "$respaldo/commit-anterior" ] || [ ! -f "$respaldo/editados.tar.gz" ]; then
  aviso "No hay un despliegue guardado para deshacer."
  exit 0
fi
IFS= read -r anterior < "$respaldo/commit-anterior" || true
git -C "$POS_DOCROOT" cat-file -e "$anterior^{commit}" 2>/dev/null || \
  falla "El commit del respaldo no existe en el sitio."
printf '  Se volverá al commit %s.\n' "$anterior"
confirmar

editados=()
while IFS= read -r -d '' archivo; do editados+=("$archivo"); done \
  < <(git -C "$POS_DOCROOT" diff --name-only -z HEAD)
existentes=()
for archivo in ${editados[@]+"${editados[@]}"}; do
  [ ! -e "$POS_DOCROOT/$archivo" ] || existentes+=("$archivo")
done
if [ "${#existentes[@]}" -gt 0 ]; then
  tar -czf "$respaldo/editados-antes-de-volver.tar.gz" -C "$POS_DOCROOT" -- "${existentes[@]}"
  ok "Cambios recientes guardados antes de volver."
fi

git -C "$POS_DOCROOT" reset --hard "$anterior"
tar -xzf "$respaldo/editados.tar.gz" -C "$POS_DOCROOT"
mv -- "$POS_RESPALDOS/ultimo" "$POS_RESPALDOS/ultimo.usado"
ok "Se restauró el commit anterior y los archivos editados a mano."
codigo="$(http_codigo /)"
if [ "$codigo" = 200 ]; then ok "El sitio respondió 200."; else aviso "El sitio respondió HTTP $codigo. Revise el acceso."; fi
