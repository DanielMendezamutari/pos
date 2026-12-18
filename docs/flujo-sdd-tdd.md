# Flujo SDD + TDD

SDD = *Spec-Driven Development*: primero se escribe qué debe hacer el sistema (spec), después el código.
TDD = *Test-Driven Development*: primero la prueba que falla, después el código que la hace pasar.

## Pasos por cada cambio

1. **Spec** `specs/NNN-tema/spec.md`: historias, criterios de aceptación verificables, decisiones (D1…) y lo que falta validar.
2. **Pruebas en rojo** en `tests/` (PHPUnit). Deben fallar por la razón correcta (función que no existe, comportamiento distinto), no por un error de la prueba.
3. **Encargo** `specs/NNN-tema/codex/paso-N.md`: qué construir, límites, cómo comprobar.
4. **Implementación** (Codex) hasta verde, sin tocar pruebas.
5. **QA** (Claude): todas las pruebas, revisión de código, navegador, logs.
6. **Correcciones** `codex/paso-N-correcciones.md` en loop hasta verde.
7. **Cierre**: commit local (Conventional Commits, en inglés), estado de la spec, `continuidad.md`.

Cambios chicos (bug, ajuste): mismo ciclo, más corto, pero **siempre** con prueba.

## Roles

| Quién | Hace |
|---|---|
| Dueño | Decide negocio, aprueba push y producción |
| Claude | PM + QA: spec, pruebas, encargos, revisión |
| Codex | Programa |

## Tipos de prueba

- `tests/Unit`: lógica pura, sin BD.
- `tests/Db`: contra la BD local (`.env.testing`).
- `tests/Caracterizacion`: fijan el comportamiento actual antes de refactorizar.
- `tests/Seguridad`: reglas estáticas (sin credenciales en código, `.htaccess`, etc.).
