<?php

require_once __DIR__ . '/env.php';

if (!function_exists('pos_error_ref')) {
    function pos_error_ref(): string
    {
        return strtoupper(bin2hex(random_bytes(4)));
    }
}

if (!function_exists('pos_error_es_conexion')) {
    function pos_error_es_conexion(Throwable $e): bool
    {
        return ($e instanceof PDOException
                && in_array((int) ($e->errorInfo[1] ?? $e->getCode()), [2006, 2013], true))
            || stripos($e->getMessage(), 'server has gone away') !== false
            || stripos($e->getMessage(), 'Lost connection') !== false;
    }
}

if (!function_exists('pos_error_mensaje_publico')) {
    function pos_error_mensaje_publico(Throwable $e, string $ref, string $entorno): string
    {
        if ($entorno === 'local') {
            $mensaje = $e->getMessage();
        } elseif (pos_error_es_conexion($e)) {
            $mensaje = 'Se perdió la conexión con la base de datos. Intenta de nuevo en unos segundos.';
        } else {
            $mensaje = 'Ocurrió un problema al procesar la solicitud. Avísale al administrador.';
        }
        return '<div class="alert alert-danger">'
            . htmlspecialchars($mensaje . ' Código: ' . $ref, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</div>';
    }
}

if (!function_exists('pos_error_log')) {
    function pos_error_log(Throwable $e, string $ref, string $dir): string
    {
        $ruta = rtrim($dir, '/\\') . '/app-' . date('Y-m-d') . '.log';
        $linea = date('Y-m-d H:i:s') . ' [' . $ref . '] ' . get_class($e)
            . ': ' . $e->getMessage() . ' ' . $e->getFile() . ':' . $e->getLine();
        $linea = str_replace(["\r", "\n"], ['\\r', '\\n'], $linea) . PHP_EOL;
        // Si falla el archivo, conservar el detalle en el log de PHP sin romper la respuesta.
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }
        if (@file_put_contents($ruta, $linea, FILE_APPEND | LOCK_EX) === false) {
            error_log($linea);
        }
        return $ruta;
    }
}

if (!function_exists('pos_error_dir_log')) {
    function pos_error_dir_log(?string $valor, string $raiz): string
    {
        if ($valor === null || $valor === '') {
            $valor = 'logs';
        }
        if ($valor[0] !== '/' && !preg_match('~^[A-Za-z]:[\\\\/]~', $valor)) {
            $valor = rtrim($raiz, '/\\') . '/' . $valor;
        }
        return rtrim($valor, '/\\');
    }
}

if (!function_exists('pos_error_estado_http')) {
    function pos_error_estado_http(array $server): int
    {
        return strcasecmp($server['HTTP_X_REQUESTED_WITH'] ?? '', 'XMLHttpRequest') === 0
            ? 200 : 500;
    }
}

if (!function_exists('pos_error_instalar')) {
    function pos_error_instalar(): void
    {
        static $instalado = false;
        date_default_timezone_set(pos_env('APP_TZ', 'America/La_Paz'));
        if ($instalado) {
            return;
        }
        $entorno = pos_env('APP_ENV', 'production');
        error_reporting(E_ALL);
        ini_set('display_errors', $entorno === 'local' ? '1' : '0');
        ini_set('log_errors', '1');
        set_exception_handler(function (Throwable $e) use ($entorno): void {
            $ref = pos_error_ref();
            pos_error_log($e, $ref, pos_error_dir_log(pos_env('LOG_DIR'), dirname(__DIR__)));
            if (!headers_sent()) {
                http_response_code(pos_error_estado_http($_SERVER));
            }
            echo pos_error_mensaje_publico($e, $ref, $entorno);
        });
        $instalado = true;
    }
}
