<?php

use PHPUnit\Framework\TestCase;

/**
 * Spec 002 · Paso 1 · RF-03: el modal de la cajera y el guardado usan el servicio nuevo.
 * Prueba estática (los bloques llaman a session/exit y no se pueden ejecutar en PHPUnit);
 * el comportamiento real lo cubre la QA de navegador.
 */
final class ConteoInicialIntegracionTest extends TestCase
{
    /** Devuelve el texto del bloque `if (isset($_GET['<clave>'])) { … }` de funciones.php. */
    private function bloqueFunciones(string $clave): string
    {
        $src = file_get_contents(POS_ROOT . '/funciones.php');
        $ini = strpos($src, "\nif (isset(\$_GET['$clave'])");
        $this->assertNotFalse($ini, "No se encontró el bloque $clave");
        $fin = strpos($src, "\nif (isset(\$_GET['", $ini + 20);
        return substr($src, $ini, $fin === false ? null : $fin - $ini);
    }

    /** Devuelve el cuerpo del método público `<nombre>` de class/class.php. */
    private function metodoClase(string $nombre): string
    {
        $src = file_get_contents(POS_ROOT . '/class/class.php');
        $ini = strpos($src, "public function $nombre(");
        $this->assertNotFalse($ini, "No se encontró $nombre");
        $fin = strpos($src, 'public function ', $ini + 20);
        return substr($src, $ini, $fin === false ? null : $fin - $ini);
    }

    public function test_el_modal_de_la_cajera_no_usa_la_consulta_de_auditoria(): void
    {
        $b = $this->bloqueFunciones('CargaModalConteoInicial');

        $this->assertStringNotContainsString('ConsultarProductosParaAuditoria', $b);
        $this->assertStringContainsString('productosParaConteo(', $b);
    }

    public function test_el_modal_decide_ya_contado_con_la_regla_por_turno(): void
    {
        $b = $this->bloqueFunciones('CargaModalConteoInicial');

        $this->assertStringContainsString('buscarConteoDelTurno(', $b);
        $this->assertStringNotContainsString('VerificarConteoInicialHoy(', $b);
    }

    public function test_el_guardado_usa_la_misma_regla_y_no_la_fecha_de_calendario(): void
    {
        $m = $this->metodoClase('RegistrarConteoInicialCajero');

        $this->assertStringContainsString('buscarConteoDelTurno(', $m);
        $this->assertStringNotContainsString('CURDATE()', $m);
    }

    public function test_la_auditoria_del_administrador_sigue_igual_en_este_paso(): void
    {
        $this->assertStringContainsString('ConsultarProductosParaAuditoria(', $this->bloqueFunciones('BuscaProductosAuditoria'));
    }

    public function test_el_servicio_nuevo_vive_en_su_propio_archivo_y_se_incluye(): void
    {
        $this->assertFileExists(POS_ROOT . '/class/class.conteo_inicial.php');
        $this->assertStringContainsString('class.conteo_inicial.php', file_get_contents(POS_ROOT . '/funciones.php'));
    }
}
