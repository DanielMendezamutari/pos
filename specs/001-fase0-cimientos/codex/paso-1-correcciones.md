# Correcciones · Spec 001 paso 1

Buen trabajo: 17/17 en verde y código limpio. QA encontró 4 fallas que las pruebas no cubrían. Ahora hay pruebas nuevas en `tests/Unit/ErroresTest.php` (RF-08) y la spec tiene RF-08 y D6.

## Fallas (reproducidas por QA)

1. **`LOG_DIR=` vacío** → `pos_env` devuelve `''` (no el defecto) → se intenta escribir `/app-AAAA-MM-DD.log` en la raíz del disco; cae a `error_log`.
2. **`LOG_DIR=logs` relativo** (es el valor de `.env.example`) → se resuelve contra el directorio actual del script: corriendo desde `/tmp` creó `/tmp/logs/`. En web, `api/*.php` dejaría logs en `api/logs/`.
3. **Hora del log en UTC**: la zona se fija recién en el constructor de `Db`; un error antes de conectar (o en un script sin `Db`) loguea en UTC.
4. **HTTP 500 rompe los modales actuales**: `assets/script/jsconteo_inicial.js:49-58` usa `$.get(...).fail(...)`; con 500 la cajera ve "Error al conectar con el servidor." y nunca el mensaje con código. Ver D6.

## Qué cambiar (solo `config/errores.php`)

- Agregar `pos_error_dir_log(?string $valor, string $raiz): string` y `pos_error_estado_http(array $server): int` según RF-08.
- `pos_error_instalar()`:
  - Fijar `date_default_timezone_set(pos_env('APP_TZ', 'America/La_Paz'))` **en cada llamada, antes** del corte por `$instalado` (la prueba fuerza UTC y vuelve a llamar).
  - El manejador usa `pos_error_dir_log(pos_env('LOG_DIR'), dirname(__DIR__))` y `http_response_code(pos_error_estado_http($_SERVER))` si no se enviaron cabeceras.

## Límites

Igual que `paso-1.md`. No tocar pruebas.

## Cómo comprobar

```sh
/Applications/XAMPP/xamppfiles/bin/php vendor/bin/phpunit --testsuite unit,seguridad
```

Todo verde (20 pruebas).
