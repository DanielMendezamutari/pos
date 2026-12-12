# Continuidad · Spec 001

Estado: **PARCIAL** (2026-12-11)

## Hecho
- Docs SDD: `AGENTS.md`, `CLAUDE.md`, `docs/` (arquitectura, entornos, hallazgo 2006, luces billar, roadmap, flujo).
- PHPUnit 9.6 (`composer.json`, plataforma PHP 8.2). Pruebas en rojo: commit `e05aa4c`.
- `.env`, `.env.testing` (BD local `pos_joker`) y `.env.produccion` creados en local (permisos 600, fuera de git).
- Copia de producción: `~/pos-backups/prod-20261211-2256.sql.gz`.
- Encargo `codex/paso-1.md` lanzado.

## Pendiente
- QA del paso 1 de Codex.
- Encender MySQL de XAMPP (requiere clave de macOS), crear `pos_joker`, importar copia, correr `--testsuite db`.
- QA en navegador: login + POS + modal de Inventario Inicial en local.
- Dueño: forma de despliegue, versión PHP de producción, usuario MySQL solo lectura.
- Borrar `video_tutorial_cajera/backup/classconexion.produccion.php` cuando el dueño confirme (credenciales en texto plano).
