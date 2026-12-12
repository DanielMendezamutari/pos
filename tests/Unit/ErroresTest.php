<?php

use PHPUnit\Framework\TestCase;

/** Spec 001 · RF-02 */
final class ErroresTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once POS_ROOT . '/config/env.php';
        require_once POS_ROOT . '/config/errores.php';
    }

    private function errorConexion(): PDOException
    {
        // Igual al error real de producción (2026-12-11).
        $e = new PDOException('SQLSTATE[HY000]: General error: 2006 MySQL server has gone away');
        $e->errorInfo = ['HY000', 2006, 'MySQL server has gone away'];
        return $e;
    }

    public function test_ref_8_caracteres_alfanumericos(): void
    {
        $ref = pos_error_ref();
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}$/', $ref);
        $this->assertNotSame($ref, pos_error_ref());
    }

    public function test_detecta_errores_de_conexion(): void
    {
        $this->assertTrue(pos_error_es_conexion($this->errorConexion()));

        $lost = new PDOException('SQLSTATE[HY000]: General error: 2013 Lost connection to MySQL server during query');
        $lost->errorInfo = ['HY000', 2013, 'Lost connection'];
        $this->assertTrue(pos_error_es_conexion($lost));

        $this->assertFalse(pos_error_es_conexion(new PDOException('SQLSTATE[42S22]: Column not found')));
        $this->assertFalse(pos_error_es_conexion(new RuntimeException('otra cosa')));
    }

    public function test_produccion_conexion_mensaje_amigable_sin_detalles(): void
    {
        $m = pos_error_mensaje_publico($this->errorConexion(), 'ABCD1234', 'production');

        $this->assertStringContainsString('Se perdió la conexión con la base de datos', $m);
        $this->assertStringContainsString('Intenta de nuevo', $m);
        $this->assertStringContainsString('Código: ABCD1234', $m);
        foreach (['SQLSTATE', '/home/', '.php', 'Stack trace', 'PDOException', 'gone away'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $m, "No debe mostrar: $prohibido");
        }
    }

    public function test_produccion_error_generico(): void
    {
        $e = new RuntimeException('Undefined index codsucursal in /home/vnplktsg/joker.ribersoft.com/funciones.php');
        $m = pos_error_mensaje_publico($e, 'ZZZZ9999', 'production');

        $this->assertStringContainsString('Ocurrió un problema', $m);
        $this->assertStringContainsString('Código: ZZZZ9999', $m);
        $this->assertStringNotContainsString('/home/', $m);
        $this->assertStringNotContainsString('RuntimeException', $m);
        $this->assertStringNotContainsString('codsucursal', $m);
    }

    public function test_local_muestra_detalle_escapado(): void
    {
        $e = new RuntimeException('falla <b>x</b>');
        $m = pos_error_mensaje_publico($e, 'LOCAL001', 'local');

        $this->assertStringContainsString('falla &lt;b&gt;x&lt;/b&gt;', $m);
        $this->assertStringContainsString('Código: LOCAL001', $m);
    }

    public function test_log_escribe_detalle_completo_con_ref(): void
    {
        $dir = sys_get_temp_dir() . '/pos-logs-' . uniqid();
        $ruta = pos_error_log($this->errorConexion(), 'LOGREF01', $dir);

        $this->assertSame($dir . '/app-' . date('Y-m-d') . '.log', $ruta);
        $txt = (string) file_get_contents($ruta);
        $this->assertStringContainsString('LOGREF01', $txt);
        $this->assertStringContainsString('PDOException', $txt);
        $this->assertStringContainsString('gone away', $txt);
        $this->assertMatchesRegularExpression('/ErroresTest\.php:\d+/', $txt);

        pos_error_log(new RuntimeException('segunda'), 'LOGREF02', $dir);
        $this->assertCount(2, array_filter(explode("\n", (string) file_get_contents($ruta))));

        unlink($ruta);
        rmdir($dir);
    }

    /** RF-08 */
    public function test_dir_log_vacio_relativo_y_absoluto(): void
    {
        $this->assertSame('/raiz/logs', pos_error_dir_log(null, '/raiz'));
        $this->assertSame('/raiz/logs', pos_error_dir_log('', '/raiz'));
        $this->assertSame('/raiz/logs', pos_error_dir_log('logs', '/raiz'));
        $this->assertSame('/raiz/var/log', pos_error_dir_log('var/log/', '/raiz'));
        $this->assertSame('/home/x/logs', pos_error_dir_log('/home/x/logs/', '/raiz'));
        $this->assertSame('C:\\pos\\logs', pos_error_dir_log('C:\\pos\\logs', '/raiz'));
    }

    /** RF-08 · D6 */
    public function test_estado_http_200_en_ajax_500_en_pagina(): void
    {
        $this->assertSame(200, pos_error_estado_http(['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']));
        $this->assertSame(200, pos_error_estado_http(['HTTP_X_REQUESTED_WITH' => 'xmlhttprequest']));
        $this->assertSame(500, pos_error_estado_http([]));
        $this->assertSame(500, pos_error_estado_http(['HTTP_X_REQUESTED_WITH' => 'otra']));
    }

    /** RF-08 */
    public function test_instalar_fija_zona_bolivia(): void
    {
        date_default_timezone_set('UTC');
        pos_error_instalar();
        restore_exception_handler();
        $this->assertSame('America/La_Paz', date_default_timezone_get());
    }
}
