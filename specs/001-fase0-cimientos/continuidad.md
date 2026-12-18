# Continuidad · Spec 001

Estado: **TERMINADO y EN PRODUCCIÓN** (2026-12-17). Producción en `c03465d`; el dueño probó login y POS: OK.

## Evidencia
| Qué | Resultado |
|---|---|
| PHPUnit (unit + seguridad + db) | 23/23, 102 aserciones |
| QA navegador (`qa001.js`, Apache XAMPP en :8088) | 8/8 |
| `.htaccess`: `.env`, `.env.example`, `docs/`, `logs/`, `tests/`, `composer.json`, `AGENTS.md` | 403 |
| Fallas QA paso 1 corregidas | 4/4 |

## Ambiente local
- BD `pos_joker` = copia de producción (dump 2026-12-11 22:56). Import: `sed 's/utf8mb3/utf8/g'` porque local es MariaDB 10.4.
- Cuenta QA local: `QACAJERO` / `QA2026`, cajera sucursal 6 (solo existe en `pos_joker` local).
- El puerto 80 lo usa Herd (nginx). Para QA se usa el Apache de XAMPP como usuario en `127.0.0.1:8088` con config en el scratchpad (necesita `<FilesMatch \.php$> SetHandler application/x-httpd-php`).

## Paso 2 · scripts de despliegue (2026-12-17, TERMINADO en local)
- Forma de despliegue decidida por el dueño (2026-12-15): estilo `rb-despliegue`, scripts por pasos en la Terminal de cPanel con confirmación `SI`.
- Scripts en `despliegue/` (`0-revisar`, `1-env`, `2-actualizar`, `3-volver-atras`, `comun.sh`, `LEEME.txt`). Se ejecutan desde `~/pos-despliegue`, fuera del sitio.
- Encargos: `codex/paso-2-despliegue.md`, `codex/paso-2-correcciones.md` (5 correcciones en 2 rondas).
- Pruebas: `tests/despliegue/pruebas.sh` → **20/20**. Requiere MariaDB de pruebas en `127.0.0.1:3407` (base `qa_despliegue`, usuario `qa_deploy`, clave por defecto del script). Se puede levantar temporal con `mysql_install_db` + `sbin/mysqld --no-defaults --port=3407` de XAMPP.
- `.htaccess` niega también `despliegue/` por web.

## Despliegue en producción (2026-12-17, HECHO)
- PR #1 unido a `main` (`dec96b2`); PR #2 (corrección `/dev/fd`) unido (`c03465d`). `gh` ya autenticado: Claude abre y une los PR con OK del dueño.
- Servidor: el remoto era SSH sin llave → se cambió a HTTPS (`git remote set-url origin https://github.com/DanielMendezamutari/pos.git`; repo público).
- `class/classconexion.php` tenía `assume-unchanged` (`h` en `git ls-files -v`): se quitó para que los scripts lo respalden. Copia propia en `~/pos-respaldos/manual/classconexion-20261217-210038.php` (600).
- Paso 1 hecho: `.env` creado (600, web 403). Base `vnplktsg_joker`, usuario `vnplktsg_daniel`.
- Paso 2 **cancelado**: CloudLinux/CageFS no tiene `/dev/fd`, `< <(...)` falló y la lista de editados salió vacía en silencio.
- Corrección (paso 3, rama `fix/despliegue-sin-dev-fd`): `listar_editados` en `comun.sh` usa `mktemp` + `trap`, se detiene si falla y lista antes del `SI`. Encargo `codex/paso-3-sin-dev-fd.md`. Pruebas c13–c13d → suite **24/24**.
- `whatsapp_bot/verificar_y_levantar.sh` editado en el servidor: el dueño dice que el bot ya no se usa; el paso 2 lo reemplaza (queda en el respaldo).
- Paso 2 hecho tras la corrección: `b7b3290..c03465d` fast-forward, respaldo `~/pos-respaldos/20261217-211909`, sitio 200.
- Verificado desde internet: `/`, `/index.php` 200; `.env`, `.env.example`, `AGENTS.md`, `CLAUDE.md`, `composer.*`, `phpunit.xml`, `docs/`, `specs/`, `tests/`, `despliegue/`, `logs/` → 403; `config/env.php` y `class/classconexion.php` → 200 con 0 bytes. Portada sin SQLSTATE ni rutas.
- Volver atrás si hiciera falta: `bash ~/pos-despliegue/3-volver-atras.sh` (vuelve a `b7b3290` con la conexión vieja).

## Pendiente
- Dueño: usuario MySQL solo lectura (`vnplktsg_lectura`), borrar `video_tutorial_cajera/backup/classconexion.produccion.php`.
- Revisar si `docs/entornos.md` debe seguir en un repo público (nombra el usuario MySQL, sin clave).
- Mejora de scripts: `2-actualizar.sh` reemplaza todos los editados aunque los commits no los toquen (pasó con el script del bot, sin uso).
- Siguiente: spec 002 — optimizar `ConsultarProductosParaAuditoria` (la consulta es la causa principal del 2006; ver hallazgo).
