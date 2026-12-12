<?php

use PHPUnit\Framework\TestCase;

/** Spec 001 · RF-01 */
final class EnvTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once POS_ROOT . '/config/env.php';
    }

    protected function tearDown(): void
    {
        putenv('POS_ENV_FILE');
        putenv('POS_TEST_CLAVE');
        pos_env_reset();
    }

    public function test_parse_basico_comentarios_y_comillas(): void
    {
        $txt = "# comentario\n\nDB_HOST=localhost\nDB_NAME = pos \nDB_PASS=\"con espacio\"\nAPP_TZ='America/La_Paz'\nLINEA_RARA\n";
        $r = pos_env_parse($txt);

        $this->assertSame('localhost', $r['DB_HOST']);
        $this->assertSame('pos', $r['DB_NAME']);
        $this->assertSame('con espacio', $r['DB_PASS']);
        $this->assertSame('America/La_Paz', $r['APP_TZ']);
        $this->assertArrayNotHasKey('LINEA_RARA', $r);
        $this->assertCount(4, $r);
    }

    public function test_parse_valor_vacio_y_con_igual(): void
    {
        $r = pos_env_parse("DB_PASS=\nTOKEN=a=b=c\n");
        $this->assertSame('', $r['DB_PASS']);
        $this->assertSame('a=b=c', $r['TOKEN']);
    }

    public function test_lee_archivo_indicado_por_POS_ENV_FILE(): void
    {
        $f = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($f, "POS_TEST_ARCHIVO=desde_archivo\n");
        putenv('POS_ENV_FILE=' . $f);
        pos_env_reset();

        $this->assertSame('desde_archivo', pos_env('POS_TEST_ARCHIVO'));
        unlink($f);
    }

    public function test_variable_de_entorno_real_gana_al_archivo(): void
    {
        $f = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($f, "POS_TEST_CLAVE=archivo\n");
        putenv('POS_ENV_FILE=' . $f);
        putenv('POS_TEST_CLAVE=real');
        pos_env_reset();

        $this->assertSame('real', pos_env('POS_TEST_CLAVE'));
        unlink($f);
    }

    public function test_defecto_si_no_existe(): void
    {
        putenv('POS_ENV_FILE=/ruta/que/no/existe/.env');
        pos_env_reset();

        $this->assertSame('America/La_Paz', pos_env('NO_EXISTE_XYZ', 'America/La_Paz'));
        $this->assertNull(pos_env('NO_EXISTE_XYZ'));
    }
}
