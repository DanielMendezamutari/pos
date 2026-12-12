# Continuidad · Spec 001

Estado: **TERMINADO en local** (2026-12-12) — falta desplegar (decisión del dueño).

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

## Pendiente
- Dueño: forma de despliegue, versión PHP de producción, usuario MySQL solo lectura, borrar `video_tutorial_cajera/backup/classconexion.produccion.php`.
- Desplegar siguiendo "Nota de despliegue" de `spec.md` (crear `.env` en el servidor ANTES de subir código).
- Siguiente: spec 002 (medir en producción primero; ver hallazgo actualizado).
