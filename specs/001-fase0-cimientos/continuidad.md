# Continuidad · Spec 001

Estado: **PARCIAL** (2026-12-11) — código y pruebas unit/seguridad en verde; falta QA con BD y navegador.

## Hecho
- Docs SDD: `AGENTS.md`, `CLAUDE.md`, `docs/`.
- PHPUnit 9.6. Commits: `e05aa4c` (pruebas rojo), `22b6012` (pruebas RF-08), `dca174d` (implementación Codex).
- Pruebas: unit + seguridad **20/20, 95 aserciones**.
- QA paso 1 encontró 4 fallas (LOG_DIR vacío/relativo, hora UTC, HTTP 500 en modales AJAX); corregidas en `paso-1-correcciones.md`, verificadas a mano.
- `.env`, `.env.testing` (BD `pos_joker`) y `.env.produccion` en local (600, gitignored).
- Copia de producción: `~/pos-backups/prod-20261211-2256.sql.gz`.

## Pendiente (BLOQUEADO: MySQL local apagado, requiere clave macOS del dueño)
1. `CREATE DATABASE pos_joker` + importar copia.
2. `vendor/bin/phpunit --testsuite db`.
3. Navegador: login, POS, modal Inventario Inicial; forzar error (MySQL detenido) y ver mensaje con código en el modal.
4. Dueño: forma de despliegue, versión PHP de producción, usuario MySQL solo lectura, borrar `video_tutorial_cajera/backup/classconexion.produccion.php`.
5. Después: spec 002 (rendimiento auditoría).
