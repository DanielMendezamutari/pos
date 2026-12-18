# AGENTS.md · POS Joker (billar)

Fuente de verdad para **cualquier IA o persona** que trabaje en este repo (Claude, Codex, Gemini, Cursor…).
Si algo de aquí choca con lo que "recuerdas" de otra conversación, **manda este archivo y `docs/`**.

## Qué es

POS en PHP plano + MariaDB, adaptado a un billar (Joker). Ventas, combos, inventario, arqueos,
conteo inicial diario (auditoría), comandas (app Flutter `joker_comandas_app/`, web `meseras/`),
bot de WhatsApp (`whatsapp_bot/`). Rumbo: ser el sistema completo para billares, incluido el
control de luces de mesas (ver `docs/roadmap.md`).

## Mapa rápido

| Qué | Dónde |
|---|---|
| Conexión a BD | `class/classconexion.php` (clase `Db`) |
| Lógica de negocio (clase `Login`, ~350 métodos) | `class/class.php` (~40k líneas) |
| Respuestas AJAX/HTML de módulos | `funciones.php` (~14k líneas) |
| Pantallas | `*.php` en la raíz (`pos.php`, `ventas.php`, …) |
| Migraciones SQL manuales | `migrations/`, `bd-sql/` |
| Sistema de billar de referencia (tercero) | `billar-docker/` — ver `docs/billar/` |
| Documentación | `docs/` |
| Specs (SDD) | `specs/NNN-tema/` |
| Pruebas | `tests/` (PHPUnit) |

Detalle: `docs/arquitectura.md`.

## Entornos (resumen; detalle en `docs/entornos.md`)

- **Local**: XAMPP en `/Applications/XAMPP/xamppfiles`, BD local copia de producción.
- **Producción**: `joker.ribersoft.com` (cPanel, CloudLinux, MariaDB 11.4). Ruta `/home/vnplktsg/joker.ribersoft.com`.
- Credenciales: **solo en `.env`** (fuera de git). Nunca en código, docs, commits ni chats.
- Producción se consulta **solo lectura**. Escribir en producción (incluido crear índices) requiere OK explícito del dueño.

## Cómo se trabaja: SDD + TDD

Detalle: `docs/flujo-sdd-tdd.md`.

1. **Spec** en `specs/NNN-tema/spec.md` (historias, criterios de aceptación, decisiones).
2. **Pruebas en rojo** (PHPUnit) que fallan por la razón correcta.
3. **Implementación** hasta verde, sin tocar las pruebas.
4. **QA**: pruebas + navegador + revisión de código.
5. Relevo en `specs/NNN-tema/continuidad.md`.

Roles: **Codex programa**; **Claude es PM y QA** (spec, pruebas, revisión). El dueño decide negocio,
push y producción.

## Reglas para quien programa

- PHP compatible con **7.4+** (no enums, no `readonly`, no `match` obligatorio): la versión de producción no está confirmada.
- Sin dependencias de runtime nuevas (producción no usa Composer). Composer es **solo para pruebas** (`require-dev`).
- Todo SQL con sentencias preparadas (`?`). Nada de concatenar entradas del usuario.
- Errores: nunca mostrar SQLSTATE, rutas ni stack a la cajera. Usar `config/errores.php` (log + mensaje amigable con código).
- Zona horaria del negocio: `America/La_Paz`.
- No tocar `class/class.php` más allá de lo que pida la spec. Funciones nuevas van en archivos nuevos (`src/` o `class/class.<modulo>.php`).
- No modificar pruebas existentes para que pasen.
- Sin commit ni push (lo hace QA/dueño).

## Comandos

```sh
composer install                 # solo dev (PHPUnit)
vendor/bin/phpunit               # todas las pruebas
vendor/bin/phpunit --testsuite unit
vendor/bin/phpunit --testsuite db # requiere MySQL local y .env.testing
```

## Deuda técnica conocida

Ver `docs/hallazgos/`. Lo grave: clase gigante, SQL sin índices, errores crudos en pantalla,
sin pruebas (hasta la spec 001).
