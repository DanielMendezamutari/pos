<?php

use PHPUnit\Framework\TestCase;

/**
 * Spec 001 · RF-03 (humo contra BD local).
 * Requiere MySQL local encendido y .env.testing (ver docs/entornos.md).
 */
final class ConexionTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once POS_ROOT . '/class/classconexion.php';
    }

    public function test_conecta_y_consulta(): void
    {
        $db = new class extends Db {
            public function pdo(): PDO
            {
                return $this->dbh;
            }
        };

        $this->assertSame('1', (string) $db->pdo()->query('SELECT 1')->fetchColumn());
        $this->assertSame(pos_env('DB_NAME'), $db->pdo()->query('SELECT DATABASE()')->fetchColumn());
    }

    public function test_zona_horaria_bolivia(): void
    {
        new class extends Db {};
        $this->assertSame('America/La_Paz', date_default_timezone_get());
    }

    public function test_tablas_principales_existen(): void
    {
        $db = new class extends Db {
            public function pdo(): PDO
            {
                return $this->dbh;
            }
        };
        foreach (['productos', 'ventas', 'detalleventas', 'conteo_inicial_diario'] as $t) {
            $n = $db->pdo()->query("SHOW TABLES LIKE '$t'")->rowCount();
            $this->assertSame(1, $n, "Falta la tabla $t en la BD local");
        }
    }
}
