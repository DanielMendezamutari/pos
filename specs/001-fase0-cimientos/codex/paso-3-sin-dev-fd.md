# Encargo para Codex · Spec 001 paso 3: scripts sin /dev/fd

## Dónde trabajas
- Carpeta `/Applications/XAMPP/xamppfiles/htdocs/pos`, rama `fix/despliegue-sin-dev-fd`.
- Lee `AGENTS.md`. Solo se tocan `despliegue/2-actualizar.sh` y `despliegue/3-volver-atras.sh` (y `comun.sh` si agregas una función compartida).

## El bug (visto en producción, 2026-12-17)
El hosting es CloudLinux con CageFS: **no existe `/dev/fd`**. La sustitución de procesos falló:

```
/home/vnplktsg/pos-despliegue/2-actualizar.sh: line 24: /dev/fd/62: No such file or directory
  ✓ No hay archivos editados a mano.      ← falso: class/classconexion.php estaba editado
```

`set -e` no lo detecta, la lista `editados` queda vacía y el script sigue: el respaldo sale sin `classconexion.php`.
Mismo patrón en `3-volver-atras.sh:23-24`.

## Qué hacer
1. Sin `<(...)` ni `>(...)` en ningún script.
2. Listar los editados a un **temporal creado con `mktemp`** (sin argumentos de ruta: debe respetar `TMPDIR`), y leerlo con el mismo `while IFS= read -r -d ''` (conserva nombres con espacios). Borrar el temporal con `trap` al salir, **también si el script falla**.
3. Si `git … diff --name-only -z HEAD` falla: `falla "No se pudo listar los archivos editados: no se cambió nada."` (o un texto que empiece igual). Nunca seguir con la lista vacía.
4. En **ambos** scripts, listar **antes** de `confirmar`. En `3-volver-atras.sh` hoy se lista después: muévelo antes (sin crear nada en disco antes del `SI`).
5. Debe funcionar en bash 3.2 (macOS) y 4.x (CloudLinux), con `set -u` y arreglos vacíos (patrón ya usado: `${arr[@]+"${arr[@]}"}`).

## Pruebas
`tests/despliegue/pruebas.sh`: ahora 24. Las nuevas son c13 (estática), c13b, c13c (git falso que falla al listar) y c13d (no quedan temporales). **No modifiques `tests/`.**
No tienes la MariaDB de pruebas; corre al menos:

```sh
for f in despliegue/*.sh; do /bin/bash -n "$f" || echo "FALLA $f"; done
bash tests/despliegue/pruebas.sh c12
bash tests/despliegue/pruebas.sh c13 2>&1 | head -5   # c13 (estática) debe pasar
```
QA corre la suite completa. Sin commit ni push.
