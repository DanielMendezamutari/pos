<?php
/**
 * Endpoint de Sincronización Segura de Fotos de Auditoría
 * Permite descargar empaquetadas las fotos recibidas por el bot de WhatsApp
 * desde el hosting hacia la estación local de auditoría.
 */

define('AUDITORIA_SYNC_SECRET', 'JOKER_AUDITORIA_SYNC_KEY_2026_9xPqLz');
$baseDir = dirname(__DIR__) . '/auditoria_fotos';

$token = $_REQUEST['token'] ?? '';
$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
    $token = $matches[1];
}

if ($token !== AUDITORIA_SYNC_SECRET) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Acceso no autorizado. Token inválido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$accion = $_GET['accion'] ?? 'descargar';
$fecha = $_GET['fecha'] ?? date('Y-m-d');

if ($accion === 'status') {
    header('Content-Type: application/json; charset=utf-8');
    $botDir = dirname(__DIR__) . '/whatsapp_bot';
    $authDir = $botDir . '/auth_info_baileys';
    $qrPath = $botDir . '/qr.html';
    $logPath = $botDir . '/bot_salida.log';
    $watchdogLog = $botDir . '/bot_watchdog.log';

    $nodePid = trim(@shell_exec('pgrep -f "node.*bot\.js" | head -n 1') ?? '');
    if (empty($nodePid)) {
        // Alternativa: buscar proceso que contenga node y bot.js
        $psCheck = @shell_exec('ps aux | grep -v grep | grep "node.*bot\.js" | awk \'{print $2}\' | head -n 1') ?? '';
        $nodePid = trim($psCheck);
    }
    $tieneSesion = is_dir($authDir) && count(glob($authDir . '/*')) > 2;
    $tieneQr = file_exists($qrPath);

    $cantLineas = intval($_GET['lineas'] ?? 20);
    $ultimasLineas = [];
    if (file_exists($logPath)) {
        $lineas = @file($logPath);
        if ($lineas) $ultimasLineas = array_map('trim', array_slice($lineas, -$cantLineas));
    }

    $colaDir = $botDir . '/cola_envios';
    $archivosCola = is_dir($colaDir) ? glob($colaDir . '/*.json') : [];
    $archivosProc = is_dir($colaDir) ? glob($colaDir . '/*.processing') : [];

    $procs = @shell_exec('ps aux | grep -E "node|bot" 2>&1') ?? '';

    echo json_encode([
        'bot_corriendo' => !empty($nodePid),
        'pid' => $nodePid ?: null,
        'procesos_ps' => array_values(array_filter(explode("\n", trim($procs)))),
        'sesion_vinculada' => $tieneSesion,
        'qr_disponible' => $tieneQr,
        'url_qr' => 'https://joker.ribersoft.com/whatsapp_bot/qr.html',
        'directorio_bot' => $botDir,
        'fotos_dir_existe' => is_dir($baseDir),
        'pendientes_cola' => count($archivosCola),
        'en_proceso_cola' => count($archivosProc),
        'ultimas_lineas_log' => $ultimasLineas
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($accion === 'ver_log') {
    header('Content-Type: application/json; charset=utf-8');
    $botDir = dirname(__DIR__) . '/whatsapp_bot';
    $logPath = $botDir . '/bot_salida.log';
    $watchdogLog = $botDir . '/bot_watchdog.log';
    $cant = intval($_GET['lineas'] ?? 100);
    $filtro = $_GET['filtro'] ?? '';

    $salidaLog = [];
    if (file_exists($logPath)) {
        $l = @file($logPath);
        if ($l) {
            if (!empty($filtro)) {
                $l = array_filter($l, fn($line) => stripos($line, $filtro) !== false);
            }
            $salidaLog = array_values(array_map('trim', array_slice($l, -$cant)));
        }
    }

    $salidaWatchdog = [];
    if (file_exists($watchdogLog)) {
        $l = @file($watchdogLog);
        if ($l) $salidaWatchdog = array_map('trim', array_slice($l, -30));
    }

    $crontab = @shell_exec('crontab -l 2>&1') ?? 'No disponible';
    $serverDate = trim(@shell_exec('date 2>&1') ?? '');

    echo json_encode([
        'total_lineas_log' => file_exists($logPath) ? count(file($logPath)) : 0,
        'servidor_hora_os' => $serverDate,
        'servidor_hora_php' => date('Y-m-d H:i:s T'),
        'crontab' => $crontab,
        'watchdog_log' => $salidaWatchdog,
        'bot_salida_log' => $salidaLog
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($accion === 'ver_cola') {
    header('Content-Type: application/json; charset=utf-8');
    $colaDir = dirname(__DIR__) . '/whatsapp_bot/cola_envios';
    $archivos = is_dir($colaDir) ? glob($colaDir . '/*') : [];
    $detalle = [];
    foreach ($archivos as $a) {
        $contenido = null;
        if (is_file($a) && (str_ends_with($a, '.json') || str_ends_with($a, '.processing'))) {
            $raw = @file_get_contents($a);
            $contenido = @json_decode($raw, true) ?: $raw;
        }
        $detalle[] = [
            'nombre' => basename($a),
            'tamano' => is_file($a) ? filesize($a) : 0,
            'modificado' => date('Y-m-d H:i:s', filemtime($a)),
            'contenido' => $contenido
        ];
    }
    echo json_encode(['total' => count($detalle), 'archivos' => $detalle], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($accion === 'solicitar_diagnostico_grupos') {
    header('Content-Type: application/json; charset=utf-8');
    $colaDir = dirname(__DIR__) . '/whatsapp_bot/cola_envios';
    if (!is_dir($colaDir)) @mkdir($colaDir, 0777, true);
    $diagCmd = ['comando' => 'diagnostico_grupos', 'timestamp' => time()];
    file_put_contents($colaDir . '/envio_00_diag_' . time() . '.json', json_encode($diagCmd));
    echo json_encode(['status' => 'solicitado', 'mensaje' => 'Comando de diagnóstico encolado']);
    exit;
}

if ($accion === 'ver_grupos') {
    header('Content-Type: application/json; charset=utf-8');
    $infoFile = dirname(__DIR__) . '/whatsapp_bot/grupos_info.json';
    if (!file_exists($infoFile)) {
        echo json_encode(['error' => 'Aún no se ha generado grupos_info.json. Ejecuta solicitar_diagnostico_grupos primero.']);
        exit;
    }
    echo file_get_contents($infoFile);
    exit;
}

if ($accion === 'fotos_recientes') {
    header('Content-Type: application/json; charset=utf-8');
    $archivos = [];
    if (is_dir($baseDir)) {
        $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($baseDir));
        foreach ($iter as $file) {
            if ($file->isFile() && preg_match('/\.(jpg|jpeg|png|webp)$/i', $file->getFilename())) {
                $archivos[] = [
                    'ruta' => str_replace('\\', '/', str_replace($baseDir . DIRECTORY_SEPARATOR, '', $file->getPathname())),
                    'nombre' => $file->getFilename(),
                    'tamano' => $file->getSize(),
                    'modificado' => date('Y-m-d H:i:s', $file->getMTime())
                ];
            }
        }
        usort($archivos, fn($a, $b) => strcmp($b['modificado'], $a['modificado']));
    }
    echo json_encode(['total' => count($archivos), 'archivos' => array_slice($archivos, 0, 30)], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($accion === 'actualizar_git') {
    header('Content-Type: application/json; charset=utf-8');
    $repoDir = dirname(__DIR__);
    $salida = [];
    $ret = 0;
    exec("cd " . escapeshellarg($repoDir) . " && git checkout -- whatsapp_bot/verificar_y_levantar.sh && git pull origin main 2>&1", $salida, $ret);
    
    $reiniciarBot = $_REQUEST['reiniciar_bot'] ?? '1';
    if ($reiniciarBot === '1') {
        @exec("pkill -9 -f 'bot.js' 2>&1");
        $sh = $repoDir . '/whatsapp_bot/verificar_y_levantar.sh';
        if (file_exists($sh)) {
            @chmod($sh, 0755);
            @exec("bash " . escapeshellarg($sh) . " >/dev/null 2>&1 &");
        }
    }

    echo json_encode([
        'status' => ($ret === 0 ? 'success' : 'error'),
        'git_salida' => $salida,
        'codigo_retorno' => $ret,
        'bot_reiniciado' => ($reiniciarBot === '1')
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($accion === 'reset_sesion') {
    $repoDir = dirname(__DIR__);
    $botDir = $repoDir . '/whatsapp_bot';
    $authDir = $botDir . '/auth_info_baileys';
    $qrPath = $botDir . '/qr.html';

    // 1. Matar proceso zombie o activo
    @exec("pkill -9 -f 'bot.js' 2>&1");

    // 2. Limpiar sesión previa desvinculada
    if (is_dir($authDir)) {
        @exec("rm -rf " . escapeshellarg($authDir));
    }

    // 3. Escribir pantalla provisional
    $esperaHtml = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta http-equiv="refresh" content="3"><title>Iniciando Bot - Joker POS</title><style>body{background:#0f172a;color:#fff;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;text-align:center;padding:50px;}.card{background:#1e293b;display:inline-block;padding:35px;border-radius:16px;border:1px solid #38bdf8;}h2{color:#38bdf8;margin-top:0;}p{color:#cbd5e1;}</style></head><body><div class="card"><h2>🔄 Generando Nuevo Código QR...</h2><p>El bot se está iniciando en segundo plano.</p><p style="color:#94a3b8;font-size:13px;">La página se actualizará automáticamente con el QR para escanear en unos segundos...</p></div></body></html>';
    @file_put_contents($qrPath, $esperaHtml);

    // 4. Levantar bot limpio
    $sh = $botDir . '/verificar_y_levantar.sh';
    if (file_exists($sh)) {
        @chmod($sh, 0755);
        @exec("bash " . escapeshellarg($sh) . " >/dev/null 2>&1 &");
    }

    // Si la llamada proviene de un formulario de navegador normal, redirigir a qr.html
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    if (strpos($accept, 'text/html') !== false && empty($_REQUEST['formato_json'])) {
        header('Location: /whatsapp_bot/qr.html');
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status' => 'success',
        'mensaje' => 'Sesión previa eliminada y bot reiniciado. El nuevo QR se está generando en qr.html.',
        'url_qr' => 'https://joker.ribersoft.com/whatsapp_bot/qr.html'
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($accion === 'guardar_gemini_key') {
    header('Content-Type: application/json; charset=utf-8');
    $k = $_POST['key'] ?? $_GET['key'] ?? '';
    if (!empty($k)) {
        file_put_contents(dirname(__DIR__) . '/gemini_key.txt', trim($k));
        echo json_encode(['status' => 'guardado']);
        exit;
    }
    echo json_encode(['error' => 'Falta key']);
    exit;
}

if ($accion === 'instalar_crontab') {
    header('Content-Type: application/json; charset=utf-8');
    $phpBin = '/opt/cpanel/ea-php82/root/usr/bin/php';
    if (!file_exists($phpBin)) $phpBin = trim(@shell_exec('which php 2>/dev/null') ?? 'php');
    $repoDir = dirname(__DIR__);

    $cronWatchdog = "*/5 * * * * cd {$repoDir}/whatsapp_bot && bash verificar_y_levantar.sh >/dev/null 2>&1";
    $cronNoche = "0 10 * * * {$phpBin} {$repoDir}/scripts/cron_auditoria_turno_noche_1000.php >/dev/null 2>&1";
    $cronTarde = "10 23 * * * {$phpBin} {$repoDir}/scripts/cron_auditoria_turno_tarde_2310.php >/dev/null 2>&1";

    $currentCron = @shell_exec('crontab -l 2>/dev/null') ?? '';
    $lineas = array_filter(explode("\n", $currentCron), function($l) {
        return !empty(trim($l)) && stripos($l, 'joker.ribersoft.com') === false;
    });

    $lineas[] = "# --- JOKER POS AUDITORIA WHATSAPP AUTOMATICA ---";
    $lineas[] = $cronWatchdog;
    $lineas[] = $cronNoche;
    $lineas[] = $cronTarde;

    $nuevoCrontab = implode("\n", $lineas) . "\n";
    $tmpFile = tempnam(sys_get_temp_dir(), 'cron_');
    file_put_contents($tmpFile, $nuevoCrontab);

    $salida = [];
    $ret = 0;
    exec("crontab " . escapeshellarg($tmpFile) . " 2>&1", $salida, $ret);
    @unlink($tmpFile);

    $verificacion = @shell_exec('crontab -l 2>&1') ?? '';

    echo json_encode([
        'status' => ($ret === 0 ? 'success' : 'error'),
        'mensaje' => ($ret === 0 ? 'Crontab instalado con éxito' : 'Error instalando crontab'),
        'salida' => $salida,
        'crontab_actualizado' => $verificacion
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($accion === 'ejecutar_migracion') {
    header('Content-Type: application/json; charset=utf-8');
    require_once __DIR__ . '/../class/classconexion.php';
    class RemoteMigrator extends Db {
        public function run() {
            $res = [];
            // 1. Asegurar es_entrenamiento en arqueocaja
            try {
                $this->dbh->exec("ALTER TABLE `arqueocaja` ADD COLUMN IF NOT EXISTS `es_entrenamiento` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '0=Turno Operativo Real, 1=Sesion de Prueba' AFTER `statusarqueo`");
                $res[] = "OK: arqueocaja.es_entrenamiento asegurado";
            } catch (PDOException $e) {
                $res[] = "Arqueocaja: " . $e->getMessage();
            }

            // 2. Eliminar es_entrenamiento de ventas si existe para evitar romper INSERT INTO ventas de class.php
            try {
                $checkVentas = $this->dbh->query("SHOW COLUMNS FROM `ventas` LIKE 'es_entrenamiento'")->fetchAll();
                if (!empty($checkVentas)) {
                    $this->dbh->exec("ALTER TABLE `ventas` DROP COLUMN `es_entrenamiento`");
                    $res[] = "OK: Se elimino es_entrenamiento de ventas para proteger RegistrarVentas()";
                } else {
                    $res[] = "OK: Ventas ya se encuentra limpia y compatible (31 columnas)";
                }
            } catch (PDOException $e) {
                $res[] = "Ventas cleanup: " . $e->getMessage();
            }

            return $res;
        }
    }
    $m = new RemoteMigrator();
    echo json_encode(['status' => 'success', 'resultado' => $m->run()], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($accion === 'consultar_arqueos') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        require_once __DIR__ . '/../class/classconexion.php';
        class InfoArqueos extends Db {
            public function getArqueos() {
                parent::__construct();
                $stmt = $this->dbh->query("SELECT a.*, c.codsucursal, c.nomcaja 
                                           FROM arqueocaja a 
                                           JOIN cajas c ON a.codcaja = c.codcaja 
                                           ORDER BY a.codarqueo DESC LIMIT 25");
                return $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
        }
        $ia = new InfoArqueos();
        echo json_encode(['status' => 'success', 'arqueos' => $ia->getArqueos()], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        echo json_encode(['status' => 'error', 'mensaje' => $e->getMessage()], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if ($accion === 'ejecutar_cron_auditoria') {
    header('Content-Type: application/json; charset=utf-8');
    $turno = $_GET['turno'] ?? 'noche';
    $fecha = $_GET['fecha'] ?? '';
    $script = ($turno === 'tarde') ? (dirname(__DIR__) . '/scripts/cron_auditoria_turno_tarde_2310.php') : (dirname(__DIR__) . '/scripts/cron_auditoria_turno_noche_1000.php');
    $salida = [];
    $ret = 0;
    $cmd = "php " . escapeshellarg($script);
    if (!empty($fecha)) {
        $cmd .= " " . escapeshellarg($fecha);
    }
    exec($cmd . " 2>&1", $salida, $ret);
    echo json_encode([
        'status' => ($ret === 0 ? 'success' : 'error'),
        'cmd' => $cmd,
        'salida' => $salida,
        'codigo' => $ret
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($accion === 'encolar_envio') {
    header('Content-Type: application/json; charset=utf-8');
    $colaDir = dirname(__DIR__) . '/whatsapp_bot/cola_envios';
    if (!is_dir($colaDir)) @mkdir($colaDir, 0777, true);

    $texto = $_POST['texto'] ?? $_GET['texto'] ?? '';
    $pdfPath = $_POST['pdfPath'] ?? $_GET['pdfPath'] ?? '';
    $caption = $_POST['caption'] ?? $_GET['caption'] ?? '';
    $jid = $_POST['jid'] ?? $_GET['jid'] ?? '';

    // Manejar subida de archivo PDF vía multipart/form-data
    if (isset($_FILES['pdf']) && $_FILES['pdf']['error'] === UPLOAD_ERR_OK) {
        $adjuntosDir = $colaDir . '/adjuntos';
        if (!is_dir($adjuntosDir)) @mkdir($adjuntosDir, 0777, true);
        $nombreDestino = time() . '_' . preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $_FILES['pdf']['name']);
        $destinoFinal = $adjuntosDir . '/' . $nombreDestino;
        if (move_uploaded_file($_FILES['pdf']['tmp_name'], $destinoFinal)) {
            $pdfPath = $destinoFinal;
        }
    } elseif (!empty($_POST['base64_pdf'])) {
        $adjuntosDir = $colaDir . '/adjuntos';
        if (!is_dir($adjuntosDir)) @mkdir($adjuntosDir, 0777, true);
        $nombreDoc = $_POST['pdf_nombre'] ?? ('informe_' . date('Ymd_His') . '.pdf');
        $destinoFinal = $adjuntosDir . '/' . time() . '_' . $nombreDoc;
        $pdfData = base64_decode($_POST['base64_pdf']);
        if ($pdfData !== false) {
            file_put_contents($destinoFinal, $pdfData);
            $pdfPath = $destinoFinal;
        }
    }

    $datos = [
        'texto' => $texto,
        'pdfPath' => $pdfPath,
        'caption' => $caption,
        'jid' => $jid,
        'creado' => date('Y-m-d H:i:s')
    ];

    $archivoId = 'envio_' . time() . '_' . rand(100, 999) . '.json';
    file_put_contents($colaDir . '/' . $archivoId, json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    echo json_encode([
        'status' => 'encolado',
        'archivo' => $archivoId,
        'tiene_pdf' => !empty($pdfPath),
        'mensaje' => 'Envío encolado con éxito para WhatsApp'
    ]);
    exit;
}

// Validar formato de fecha (YYYY-MM-DD) para descargar
if ($accion === 'descargar' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Formato de fecha inválido. Use YYYY-MM-DD.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($accion === 'listar') {
    header('Content-Type: application/json; charset=utf-8');
    if (!is_dir($baseDir)) {
        echo json_encode(['fechas' => []]);
        exit;
    }

    $fechasDisponibles = [];
    $carpetas = scandir($baseDir);
    foreach ($carpetas as $f) {
        if ($f === '.' || $f === '..' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) continue;
        $rutaDia = $baseDir . '/' . $f;
        if (is_dir($rutaDia)) {
            $sucursales = [];
            $totalFotos = 0;
            $items = scandir($rutaDia);
            foreach ($items as $suc) {
                if ($suc === '.' || $suc === '..' || !is_dir($rutaDia . '/' . $suc)) continue;
                $archivos = glob($rutaDia . '/' . $suc . '/*.{jpg,jpeg,png,webp}', GLOB_BRACE);
                $cant = count($archivos);
                $totalFotos += $cant;
                $sucursales[$suc] = $cant;
            }
            $fechasDisponibles[] = [
                'fecha' => $f,
                'total_fotos' => $totalFotos,
                'sucursales' => $sucursales
            ];
        }
    }

    usort($fechasDisponibles, fn($a, $b) => strcmp($b['fecha'], $a['fecha']));
    echo json_encode(['fechas' => $fechasDisponibles], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($accion === 'descargar') {
    $rutaDia = $baseDir . '/' . $fecha;
    if (!is_dir($rutaDia)) {
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => "No se encontraron fotos para la fecha: {$fecha}"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!class_exists('ZipArchive')) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'La extensión ZipArchive no está habilitada en el servidor.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $zip = new ZipArchive();
    $zipTempFile = tempnam(sys_get_temp_dir(), 'auditoria_zip_');
    if ($zip->open($zipTempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'No se pudo crear el archivo ZIP temporal.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Agregar todos los archivos recursivamente
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($rutaDia, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );

    $archivosAgregados = 0;
    foreach ($files as $name => $file) {
        if (!$file->isDir()) {
            $filePath = $file->getRealPath();
            $relativePath = substr($filePath, strlen($rutaDia) + 1);
            $zip->addFile($filePath, $relativePath);
            $archivosAgregados++;
        }
    }
    $zip->close();

    if ($archivosAgregados === 0) {
        @unlink($zipTempFile);
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => "La carpeta del día {$fecha} existe pero está vacía."], JSON_UNESCAPED_UNICODE);
        exit;
    }

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="auditoria_fotos_' . $fecha . '.zip"');
    header('Content-Length: ' . filesize($zipTempFile));
    header('Pragma: no-cache');
    header('Expires: 0');

    readfile($zipTempFile);
    @unlink($zipTempFile);
    exit;
}
