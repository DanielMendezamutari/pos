<?php

use PHPUnit\Framework\TestCase;

/**
 * Spec 002 · Paso 1 · RF-01 productosParaConteo: misma lista que hoy ve la cajera, sin la consulta pesada.
 * Caracterización contra la copia de producción local. El oráculo es la parte externa (FROM/JOIN/WHERE/ORDER)
 * de ConsultarProductosParaAuditoria, copiada tal cual: el conjunto y el orden de productos no dependen de las
 * subconsultas de ventas, que solo agregan columnas.
 */
final class ConteoInicialProductosTest extends TestCase
{
    /** @var PDO */
    private static $pdo;

    public static function setUpBeforeClass(): void
    {
        require_once POS_ROOT . '/class/classconexion.php';
        require_once POS_ROOT . '/class/class.conteo_inicial.php';
        $db = new class extends Db {
            public function pdo(): PDO
            {
                return $this->dbh;
            }
        };
        self::$pdo = $db->pdo();
    }

    /** @return array<int, array<string, string|null>> */
    private function oraculo(int $suc): array
    {
        $st = self::$pdo->prepare("SELECT
            productos.idproducto, productos.codproducto, productos.producto, marcas.nommarca
            FROM productos
            LEFT JOIN marcas ON productos.codmarca = marcas.codmarca
            LEFT JOIN familias ON productos.codfamilia = familias.codfamilia
            LEFT JOIN presentaciones ON productos.codpresentacion = presentaciones.codpresentacion
            WHERE productos.codsucursal = ?
            ORDER BY productos.producto ASC");
        $st->execute([$suc]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<int, array<string, string|null>> */
    private function soloCampos(array $filas): array
    {
        return array_map(static function (array $f): array {
            return [
                'idproducto' => (string) $f['idproducto'],
                'codproducto' => (string) $f['codproducto'],
                'producto' => (string) $f['producto'],
                'nommarca' => $f['nommarca'] === null ? null : (string) $f['nommarca'],
            ];
        }, $filas);
    }

    public function sucursales(): array
    {
        return [[1], [2], [3], [4], [5], [6]];
    }

    /** @dataProvider sucursales */
    public function test_misma_lista_orden_y_datos_que_hoy(int $suc): void
    {
        $svc = new ConteoInicialService(self::$pdo);

        $nueva = $this->soloCampos($svc->productosParaConteo($suc));
        $vieja = $this->soloCampos($this->oraculo($suc));

        $this->assertSame(count($vieja), count($nueva), "Sucursal $suc: cantidad de productos");
        $this->assertSame($vieja, $nueva, "Sucursal $suc: mismos productos, orden y datos");
    }

    public function test_lujan_abre_en_menos_de_medio_segundo(): void
    {
        $svc = new ConteoInicialService(self::$pdo);

        $t = microtime(true);
        $filas = $svc->productosParaConteo(6);
        $seg = microtime(true) - $t;

        $this->assertNotEmpty($filas);
        $this->assertLessThan(0.5, $seg, sprintf('Tardó %.2f s', $seg));
    }

    public function test_sucursal_inexistente_devuelve_lista_vacia(): void
    {
        $svc = new ConteoInicialService(self::$pdo);

        $this->assertSame([], $svc->productosParaConteo(999999));
    }
}
