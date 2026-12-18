# Spec 001 · Fase 0: cimientos (config por entorno, errores amigables, pruebas)

Estado: **Implementada en local 2026-12-12** (23 pruebas, QA navegador 8/8; sin desplegar) · Rama: `chore/fase-0-cimientos` · Fecha: 2026-12-11

## Contexto

- Credenciales de BD escritas en `class/classconexion.php`; local y producción se cambian editando el archivo (riesgo de subir `pos_tutorial` o credenciales).
- `class/class.php` fuerza `display_errors=1`: la cajera ve SQLSTATE y rutas del servidor (ver `docs/hallazgos/2026-12-11-error-2006-auditoria.md`).
- No hay pruebas automáticas.
- Zona horaria `America/Caracas`; el negocio está en Bolivia.

## Historias

**H1 — Configuración por entorno.** Como dueño, quiero que local y producción se diferencien por un `.env`, para no editar código al desplegar ni filtrar contraseñas.
- E1: con `.env` local, el sistema se conecta a la BD local; con `.env` de producción, a producción, sin cambiar código.
- E2: `class/classconexion.php` no contiene host, usuario ni contraseña.
- E3: el `.env` no se puede descargar por web ni entra a git.

**H2 — Errores amigables.** Como cajera, si algo falla quiero un mensaje claro con un código, no un error técnico.
- E1: en `APP_ENV=production`, ante una excepción no atrapada se muestra "Ocurrió un problema…" + código de referencia; sin SQLSTATE, rutas, ni nombres de clases.
- E2: si es pérdida de conexión (2006/2013), el mensaje dice que se perdió la conexión y que intente de nuevo.
- E3: el detalle completo queda en `logs/app-AAAA-MM-DD.log` con el mismo código.
- E4: en `APP_ENV=local` se ve el mensaje técnico (para depurar).

**H3 — Pruebas.** Como equipo, quiero PHPUnit funcionando para trabajar con TDD.

## Requisitos (contratos exactos)

- **RF-01** `config/env.php`
  - `pos_env_parse(string $contenido): array` — parsea texto `.env`: `CLAVE=valor`, ignora líneas vacías y `#`, quita comillas simples/dobles que envuelven el valor, recorta espacios. No falla con líneas sin `=` (las ignora).
  - `pos_env(string $clave, ?string $defecto = null): ?string` — orden: `getenv($clave)` real → archivo `.env` → `$defecto`. El archivo se lee una vez (caché estático). Ruta: `getenv('POS_ENV_FILE')` si existe, si no `dirname(__DIR__) . '/.env'`.
  - `pos_env_reset(): void` — limpia la caché (para pruebas).
- **RF-02** `config/errores.php`
  - `pos_error_ref(): string` — 8 caracteres `[A-Z0-9]`.
  - `pos_error_es_conexion(Throwable $e): bool` — true si es `PDOException` con código de error de driver 2006 o 2013, o mensaje contiene `server has gone away` / `Lost connection`.
  - `pos_error_mensaje_publico(Throwable $e, string $ref, string $entorno): string`
    - `production`: si es conexión → contiene `Se perdió la conexión con la base de datos` y `Intenta de nuevo`; si no → contiene `Ocurrió un problema`. Siempre contiene `Código: {ref}`. Nunca contiene `SQLSTATE`, `/home/`, `.php`, `Stack trace` ni el nombre de la clase de la excepción.
    - `local`: contiene el mensaje de la excepción y `Código: {ref}`.
    - Texto escapado con `htmlspecialchars`.
  - `pos_error_log(Throwable $e, string $ref, string $dir): string` — agrega una línea a `{dir}/app-{Y-m-d}.log` con fecha-hora, ref, clase, mensaje y `archivo:línea`; crea la carpeta si no existe; devuelve la ruta del archivo.
  - `pos_error_instalar(): void` — `display_errors` = `'1'` solo si `APP_ENV=local`, si no `'0'`; `log_errors=1`; registra `set_exception_handler` que: genera ref, hace log en `pos_env('LOG_DIR', raíz.'/logs')`, responde HTTP 500 si no se enviaron cabeceras, imprime el mensaje público.
- **RF-03** `class/classconexion.php`
  - Requiere `config/env.php` y `config/errores.php`, y llama `pos_error_instalar()` una vez.
  - `Db` lee `DB_HOST`, `DB_PORT` (def. `3306`), `DB_NAME`, `DB_USER`, `DB_PASS` (def. `''`) de `pos_env`.
  - `date_default_timezone_set(pos_env('APP_TZ', 'America/La_Paz'))`.
  - DSN con `charset=utf8` (se mantiene `SET NAMES utf8`), `ERRMODE_EXCEPTION`, `EMULATE_PREPARES=false` (igual que hoy).
  - Si falla la conexión: no `die()` con el mensaje crudo; lanza/propaga la excepción para que el manejador muestre el mensaje público.
  - Mantener la API pública actual (`$this->dbh`, `SetNames()`, `include("timezones_class.php")`).
- **RF-04** `class/class.php`: quitar `ini_set('display_errors', '1')` y `error_reporting(E_ALL)` forzados de la cabecera (los maneja `pos_error_instalar`). Ningún otro cambio en ese archivo.
- **RF-05** `.env.example` con todas las claves de `docs/entornos.md`, sin valores reales.
- **RF-06** `.htaccess`: deniega acceso web a `.env*`, `logs/`, `tests/`, `specs/`, `docs/`, `vendor/`, `composer.*`, `phpunit.xml`, `AGENTS.md`, `CLAUDE.md`. Sin romper las reglas existentes.
- **RF-07** `.gitignore`: `.env`, `.env.*` excepto `.env.example`; `logs/`; `vendor/`; `.phpunit.cache/`.

- **RF-08** (QA paso 1) `config/errores.php`
  - `pos_error_dir_log(?string $valor, string $raiz): string` — vacío/null → `{raiz}/logs`; relativo → `{raiz}/{valor}`; absoluto (empieza con `/` o `X:\`) → tal cual. Sin `/` final.
  - `pos_error_estado_http(array $server): int` — `200` si `HTTP_X_REQUESTED_WITH` es `XMLHttpRequest` (sin importar mayúsculas), si no `500`.
  - `pos_error_instalar()` fija `date_default_timezone_set(pos_env('APP_TZ', 'America/La_Paz'))` (la hora del log debe ser de Bolivia aunque falle antes de conectar), usa `pos_error_dir_log` y `pos_error_estado_http($_SERVER)`.

## Decisiones

- **D1** Parser `.env` propio, sin `vlucas/phpdotenv`: producción no usa Composer; no queremos `vendor/` en el hosting.
- **D2** `America/La_Paz` en vez de `America/Caracas`: ambas UTC-4 sin horario de verano, no cambia ningún dato guardado.
- **D3** PHP 7.4+ compatible: la versión de producción no está confirmada.
- **D4** Logs en `logs/` dentro del proyecto pero bloqueados por `.htaccess` (cPanel no da carpeta fuera de webroot de forma estándar). `LOG_DIR` permite moverlos.
- **D6** AJAX responde 200 con el mensaje amigable: los modales actuales (ej. `assets/script/jsconteo_inicial.js`) solo insertan la respuesta en `success`; con 500 la cajera vería "Error al conectar con el servidor." sin código. Antes el error crudo llegaba con 200.
- **D5** Composer solo `require-dev` (PHPUnit 9.6, compatible con PHP 7.3–8.x).

## Fuera de alcance

Arreglar la consulta de auditoría (spec 002). Refactor de `class.php`.

## Por validar con el dueño

- Cómo se despliega a producción (FTP, git pull, cPanel Git).
- Versión de PHP en producción.
- Crear usuario MySQL de solo lectura en cPanel.

## Nota de despliegue

1. Crear `.env` en el servidor (`APP_ENV=production`, credenciales actuales) **antes** de subir el código.
2. Subir: `config/`, `class/classconexion.php`, `class/class.php`, `.htaccess`.
3. Verificar: login, abrir POS, `https://joker.ribersoft.com/.env` debe dar 403.
4. Volver atrás: restaurar el `classconexion.php` anterior (copia en el servidor).
