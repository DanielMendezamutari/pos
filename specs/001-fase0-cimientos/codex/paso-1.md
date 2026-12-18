# Encargo para Codex · Spec 001: cimientos (config por entorno + errores amigables)

## Dónde trabajas

- Carpeta: `/Applications/XAMPP/xamppfiles/htdocs/pos`, rama `chore/fase-0-cimientos`.
- Lee `AGENTS.md` y `specs/001-fase0-cimientos/spec.md` completa (los contratos RF-01..RF-07 son exactos).
- Estilo: PHP plano, funciones con prefijo `pos_`, compatible **PHP 7.4+** (sin enums, readonly, `match`, tipos union, named args, `str_contains`).

## Pruebas que ya existen y hoy fallan

- `tests/Unit/EnvTest.php` → RF-01.
- `tests/Unit/ErroresTest.php` → RF-02.
- `tests/Seguridad/ConfiguracionTest.php` → RF-03..RF-07.
- `tests/Db/ConexionTest.php` → RF-03 contra BD local (QA la corre; tú no tienes MySQL).

## Qué construir

1. **`config/env.php`** (nuevo): `pos_env_parse`, `pos_env`, `pos_env_reset` según RF-01. Guardas `function_exists` para que un doble `require` no falle.
2. **`config/errores.php`** (nuevo): `pos_error_ref`, `pos_error_es_conexion`, `pos_error_mensaje_publico`, `pos_error_log`, `pos_error_instalar` según RF-02.
   - Mensaje público en producción, HTML simple (un `<div class="alert alert-danger">` funciona en los modales Bootstrap actuales):
     - conexión: `Se perdió la conexión con la base de datos. Intenta de nuevo en unos segundos. Código: XXXXXXXX`
     - otro: `Ocurrió un problema al procesar la solicitud. Avísale al administrador. Código: XXXXXXXX`
   - `pos_error_instalar()` idempotente (variable estática); también registra `set_error_handler`? **No** (fuera de alcance). Solo `set_exception_handler` + ini de display/log.
   - `random_bytes`/`random_int` para la ref.
3. **`class/classconexion.php`**: según RF-03. Conserva `include("timezones_class.php")`, propiedades `protected $p; protected $dbh;`, `SetNames()`. Quita propiedades con credenciales. Requiere los dos archivos de `config/` con `__DIR__ . '/../config/...'`.
4. **`class/class.php`**: RF-04, solo las líneas `error_reporting(E_ALL);//muestro errores` e `ini_set('display_errors', '1');` de la cabecera (≈ líneas 23-26). Nada más en ese archivo.
5. **`.env.example`** (RF-05) con comentarios cortos por clave.
6. **`.htaccess`** (RF-06): agrega al **inicio**, antes de `RewriteOptions inherit`, un bloque que deniegue los archivos/carpetas indicados. Debe funcionar en Apache 2.4 y LiteSpeed: usa `RewriteRule` con `[F,L]` dentro de `<IfModule mod_rewrite.c>` **y** `<FilesMatch>` con `Require all denied` para archivos. No cambies las reglas existentes.
7. **`.gitignore`** (RF-07): agrega las entradas.

## Límites

- No modifiques nada en `tests/`, `specs/`, `docs/`, `AGENTS.md`, `CLAUDE.md`, `composer.*`, `phpunit.xml`.
- No crees ni edites `.env`, `.env.testing`, `.env.produccion`.
- No toques `video_tutorial_cajera/`, `billar-docker/`, `whatsapp_bot/`.
- Sin dependencias nuevas. Sin commit ni push.

## Cómo comprobar

```sh
/Applications/XAMPP/xamppfiles/bin/php vendor/bin/phpunit --testsuite unit,seguridad
/Applications/XAMPP/xamppfiles/bin/php -l config/env.php
/Applications/XAMPP/xamppfiles/bin/php -l config/errores.php
/Applications/XAMPP/xamppfiles/bin/php -l class/classconexion.php
```

Usa el PHP de XAMPP (8.2). Todo verde en `unit` y `seguridad`.

## Qué entregar

Resumen corto: archivos cambiados, salida de los comandos, dónde se cumple cada RF, decisiones propias.
