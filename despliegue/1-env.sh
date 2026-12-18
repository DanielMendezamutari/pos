#!/bin/bash
# Paso 1 · Crea el .env de producción a partir de la conexión actual.
source "$(dirname "$0")/comun.sh"
revisar_sitio

titulo "Paso 1 · Preparar .env"
if [ -e "$POS_DOCROOT/.env" ]; then ok ".env ya existe: no se toca."; exit 0; fi

# PHP carga la clase vieja desde su carpeta para resolver include("timezones_class.php").
# Los cuatro valores se devuelven por líneas; se rechazan saltos de línea en origen.
if datos="$(cd "$POS_DOCROOT/class" && POS_LEGACY_FILE="$POS_DOCROOT/class/classconexion.php" "$POS_PHP" -r '
    require getenv("POS_LEGACY_FILE");
    $r = new ReflectionClass("Db");
    $o = $r->newInstanceWithoutConstructor();
    foreach (["dbHost", "dbUsername", "dbPassword", "dbName"] as $nombre) {
        if (!$r->hasProperty($nombre)) { exit(2); }
        $p = $r->getProperty($nombre);
        $p->setAccessible(true);
        $v = (string) $p->getValue($o);
        if (strpos($v, "\n") !== false || strpos($v, "\r") !== false) { exit(3); }
        echo $v, "\n";
    }
' 2>/dev/null)"; then
  { IFS= read -r db_host; IFS= read -r db_user; IFS= read -r db_pass; IFS= read -r db_name; } <<< "$datos"
else
  aviso "No encontré las credenciales en el formato anterior. Escríbalas ahora."
  read -r -p 'Host: ' db_host
  read -r -p 'Base de datos: ' db_name
  read -r -p 'Usuario: ' db_user
  read -rs -p 'Contraseña: ' db_pass
  printf '\n'
fi
db_port="$POS_DB_PORT"

printf '  Host: %s\n  Puerto: %s\n  Base: %s\n  Usuario: %s\n' "$db_host" "$db_port" "$db_name" "$db_user"
confirmar

# La clave viaja solo en el entorno del proceso PHP; nunca en argumentos ni en la salida.
export POS_DB_HOST_VALUE="$db_host" POS_DB_PORT_VALUE="$db_port"
export POS_DB_NAME_VALUE="$db_name" POS_DB_USER_VALUE="$db_user" POS_DB_PASS_VALUE="$db_pass"
export POS_DOCROOT
"$POS_PHP" <<'PHP'
<?php
$err = fopen('php://stderr', 'w');
$keys = ['HOST', 'PORT', 'NAME', 'USER', 'PASS'];
$values = [];
foreach ($keys as $key) {
    $value = getenv('POS_DB_' . $key . '_VALUE');
    if ($value === false || strpos($value, "\n") !== false || strpos($value, "\r") !== false) {
        fwrite($err, "  ✗ Valor de base de datos inválido: contiene salto de línea o falta.\n");
        exit(1);
    }
    $values[$key] = $value;
}
try {
    new PDO('mysql:host=' . $values['HOST'] . ';port=' . $values['PORT'] . ';dbname=' . $values['NAME'],
        $values['USER'], $values['PASS'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (PDOException $e) {
    $message = str_replace($values['PASS'], '[oculta]', $e->getMessage());
    fwrite($err, "  ✗ No se pudo conectar a la base: $message\n");
    exit(1);
}
$path = getenv('POS_DOCROOT') . '/.env';
$temp = tempnam(getenv('POS_DOCROOT'), '.env.tmp-');
if ($temp === false) { fwrite($err, "  ✗ No se pudo crear el .env temporal.\n"); exit(1); }
try {
    chmod($temp, 0600);
    $lines = ["APP_ENV=production", "APP_TZ=America/La_Paz"];
    foreach ($keys as $key) { $lines[] = 'DB_' . $key . '="' . $values[$key] . '"'; }
    $lines[] = 'LOG_DIR=' . getenv('POS_DOCROOT') . '/logs';
    if (file_put_contents($temp, implode("\n", $lines) . "\n") === false || !rename($temp, $path)) {
        throw new RuntimeException('No se pudo guardar el .env.');
    }
} catch (Throwable $e) {
    @unlink($temp);
    fwrite($err, "  ✗ No se pudo guardar el .env.\n");
    exit(1);
}
PHP

codigo="$(http_codigo /.env)"
if [ "$codigo" != 403 ] && [ "$codigo" != 404 ]; then
  rm -f -- "$POS_DOCROOT/.env"
  falla "El .env quedaría visible desde la web (HTTP $codigo): se borró."
fi
ok ".env creado con permisos 600; la web responde HTTP $codigo."
