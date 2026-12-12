<?php
// Bootstrap de pruebas: autoload de Composer y raíz del proyecto.
require dirname(__DIR__) . '/vendor/autoload.php';

define('POS_ROOT', dirname(__DIR__));

// Las pruebas de BD usan .env.testing (si existe) en lugar de .env.
if (getenv('POS_ENV_FILE') === false && is_file(POS_ROOT . '/.env.testing')) {
    putenv('POS_ENV_FILE=' . POS_ROOT . '/.env.testing');
}
