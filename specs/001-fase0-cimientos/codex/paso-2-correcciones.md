# Correcciones · Spec 001 paso 2 (scripts de despliegue)

Buen trabajo: estructura y estilo correctos, la contraseña viaja por entorno y nunca se imprime. QA corrió la suite completa (`tests/despliegue/pruebas.sh`, ahora 20 pruebas): **9/18 en verde**. Fallas encontradas:

## 1. `mapfile` no existe en bash 3.2 (`1-env.sh:24`)
QA corre en macOS (bash 3.2) y eso arrastra c03, c03b, c04, c04b y, en cascada, c06, c08, c10 y c11b (no llega a crearse el `.env`).
Los scripts deben funcionar en **bash 3.2 y 4.x**. Reemplazar por lectura línea a línea, conservando espacios:
`{ IFS= read -r db_host; IFS= read -r db_user; IFS= read -r db_pass; IFS= read -r db_name; } <<< "$datos"`.

## 2. Arreglos vacíos con `set -u` (bash < 4.4: "unbound variable")
`2-actualizar.sh:38` y `:50`, `3-volver-atras.sh:26`: `"${editados[@]}"` con el arreglo vacío revienta en bash 3.2/4.2 (CloudLinux). Es el **segundo despliegue típico** (ya sin archivos editados). Prueba nueva: **c06c**.
Usar el patrón `${editados[@]+"${editados[@]}"}` o comprobar `${#editados[@]}` antes de cada expansión.

## 3. Si el `merge` falla, el sitio queda caído (`2-actualizar.sh:50-52`)
El `git checkout -- <editados>` ocurre antes del `merge`. Si el merge falla (p. ej. un archivo suelto en el servidor con el mismo nombre que uno nuevo del commit), `classconexion.php` queda con las credenciales de git (`root/pos`) y el POS se cae. Prueba nueva: **c09b**.
Si `merge --ff-only` falla: restaurar en el acto `editados.tar.gz` sobre el sitio, borrar `$POS_RESPALDOS/ultimo` (no hubo despliegue), y `falla "No se pudo actualizar: …. El sitio quedó como estaba."`.

## 4. Menor
- Quitar el enlace simbólico `ln -s …-editados.tar.gz` (`2-actualizar.sh:46`): con `set -e`, si ya existe aborta a mitad de camino; la ruta ya se imprime y queda en `ultimo`.

## Límites
Igual que `paso-2-despliegue.md`. No tocar `tests/`.

## Cómo comprobar
```sh
for f in despliegue/*.sh; do /bin/bash -n "$f" || echo "FALLA $f"; done
bash tests/despliegue/pruebas.sh c12
```
QA corre la suite completa.

---

# Ronda 2 · QA: 19/20 en verde

## 5. `STDERR` no existe cuando PHP lee el código por stdin (`1-env.sh` 49, 59, 64, 75)
`"$POS_PHP" <<'PHP'` ejecuta "Standard input code", donde las constantes `STDIN/STDOUT/STDERR` no están definidas. Con la conexión fallida (c04) la salida es `PHP Fatal error: Uncaught Error: Undefined constant "STDERR"` en vez de `No se pudo conectar…`.
Usar `$err = fopen('php://stderr', 'w');` al inicio del bloque y `fwrite($err, …)`. Solo eso.
