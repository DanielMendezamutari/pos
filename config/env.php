<?php

if (!function_exists('pos_env_parse')) {
    function pos_env_parse(string $contenido): array
    {
        $valores = [];
        foreach (preg_split('/\r\n|\n|\r/', $contenido) as $linea) {
            $linea = trim($linea);
            if ($linea === '' || $linea[0] === '#' || strpos($linea, '=') === false) {
                continue;
            }
            list($clave, $valor) = explode('=', $linea, 2);
            $clave = trim($clave);
            $valor = trim($valor);
            if ($clave === '') {
                continue;
            }
            $longitud = strlen($valor);
            if ($longitud >= 2 && ($valor[0] === '"' || $valor[0] === "'")
                && $valor[$longitud - 1] === $valor[0]) {
                $valor = substr($valor, 1, -1);
            }
            $valores[$clave] = $valor;
        }
        return $valores;
    }
}

// Almacenamiento compartido por el lector y el reinicio usado en pruebas.
if (!function_exists('pos_env_cache')) {
    function &pos_env_cache(): ?array
    {
        static $cache = null;
        return $cache;
    }
}

if (!function_exists('pos_env')) {
    function pos_env(string $clave, ?string $defecto = null): ?string
    {
        $valor = getenv($clave);
        if ($valor !== false) {
            return $valor;
        }
        $cache =& pos_env_cache();
        if ($cache === null) {
            $ruta = getenv('POS_ENV_FILE');
            if ($ruta === false) {
                $ruta = dirname(__DIR__) . '/.env';
            }
            $contenido = is_file($ruta) && is_readable($ruta) ? file_get_contents($ruta) : false;
            $cache = $contenido === false ? [] : pos_env_parse($contenido);
        }
        return $cache[$clave] ?? $defecto;
    }
}

if (!function_exists('pos_env_reset')) {
    function pos_env_reset(): void
    {
        $cache =& pos_env_cache();
        $cache = null;
    }
}
