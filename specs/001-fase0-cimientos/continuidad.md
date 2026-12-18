# Continuidad · Spec 001

Estado: **TERMINADO en local** (2026-12-12), scripts de despliegue listos (2026-12-17) — falta push y desplegar (decisión del dueño).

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

## Pendiente
- Dueño: push y merge a `main` (el LEEME trae los scripts desde `origin/main`), luego desplegar con pasos 0 → 1 → 2 según `despliegue/LEEME.txt`.
- Dueño: usuario MySQL solo lectura, borrar `video_tutorial_cajera/backup/classconexion.produccion.php`.
- Siguiente: spec 002 — optimizar `ConsultarProductosParaAuditoria` (la consulta es la causa principal del 2006; ver hallazgo).
