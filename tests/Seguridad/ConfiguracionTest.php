<?php

use PHPUnit\Framework\TestCase;

/** Spec 001 · RF-03..RF-07 (reglas estáticas) */
final class ConfiguracionTest extends TestCase
{
    private function leer(string $rel): string
    {
        $ruta = POS_ROOT . '/' . $rel;
        $this->assertFileExists($ruta);
        return (string) file_get_contents($ruta);
    }

    public function test_conexion_sin_credenciales_en_codigo(): void
    {
        $c = $this->leer('class/classconexion.php');

        $this->assertDoesNotMatchRegularExpression('/\$dbPassword\s*=\s*["\']/', $c);
        $this->assertDoesNotMatchRegularExpression('/\$dbHost\s*=\s*["\']/', $c);
        $this->assertStringNotContainsString('joker.ribersoft.com', $c);
        $this->assertStringNotContainsString('vnplktsg', $c);
        $this->assertStringNotContainsString('pos_tutorial', $c);
        $this->assertStringContainsString('pos_env(', $c);
        $this->assertStringContainsString('DB_HOST', $c);
        $this->assertStringContainsString('DB_PASS', $c);
    }

    public function test_conexion_usa_zona_bolivia_y_no_hace_die_con_mensaje_crudo(): void
    {
        $c = $this->leer('class/classconexion.php');

        $this->assertStringContainsString('America/La_Paz', $c);
        $this->assertStringNotContainsString('America/Caracas', $c);
        $this->assertDoesNotMatchRegularExpression('/die\s*\(.*getMessage/', $c);
        $this->assertStringContainsString('pos_error_instalar', $c);
    }

    public function test_class_php_no_fuerza_display_errors(): void
    {
        $cabecera = implode("\n", array_slice(explode("\n", $this->leer('class/class.php')), 0, 40));
        $this->assertDoesNotMatchRegularExpression("/ini_set\(\s*'display_errors'\s*,\s*'1'\s*\)/", $cabecera);
    }

    public function test_env_example_tiene_todas_las_claves_sin_valores_reales(): void
    {
        $e = $this->leer('.env.example');
        foreach (['APP_ENV', 'APP_TZ', 'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS', 'LOG_DIR'] as $k) {
            $this->assertMatchesRegularExpression('/^' . $k . '=/m', $e, "Falta $k");
        }
        $this->assertStringNotContainsString('vnplktsg', $e);
    }

    public function test_htaccess_bloquea_archivos_sensibles(): void
    {
        $h = $this->leer('.htaccess');
        foreach (['.env', 'logs', 'tests', 'specs', 'docs', 'vendor', 'composer', 'phpunit', 'AGENTS', 'CLAUDE'] as $p) {
            $this->assertStringContainsString($p, $h, "El .htaccess no menciona $p");
        }
        // Las reglas previas se mantienen.
        $this->assertStringContainsString('RewriteRule ^panel(\.php)?/meseras/?$ /meseras/ [R=301,L]', $h);
    }

    public function test_gitignore_excluye_secretos_y_artefactos(): void
    {
        $g = $this->leer('.gitignore');
        foreach (['.env', '!.env.example', 'logs/', 'vendor/', '.phpunit.cache/'] as $p) {
            $this->assertStringContainsString($p, $g, "Falta en .gitignore: $p");
        }
    }
}
