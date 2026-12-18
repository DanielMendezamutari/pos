<?php

use PHPUnit\Framework\TestCase;

/**
 * Spec 002 · Paso 1 · RF-02 buscarConteoDelTurno: el conteo pertenece a la sesión de caja (arqueo),
 * no al día de calendario. Corre sobre la BD local (copia de producción) dentro de una transacción
 * que se deshace al final: no deja datos.
 *
 * Fechas en 2030 para no chocar con conteos reales de la copia local.
 * Sucursal 3 = JOKER ULTRA (cajas 5 ULTRATARDE, 6 ULTRANOCHE).
 */
final class ConteoInicialTurnoTest extends TestCase
{
    private const SUC = 3;
    private const OTRA_SUC = 6;
    private const CAJA_NOCHE = 6;
    private const CAJA_TARDE = 5;

    /** @var PDO */
    private static $pdo;
    /** @var ConteoInicialService */
    private $svc;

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
        self::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    protected function setUp(): void
    {
        self::$pdo->beginTransaction();
        $this->svc = new ConteoInicialService(self::$pdo);
    }

    protected function tearDown(): void
    {
        if (self::$pdo->inTransaction()) {
            self::$pdo->rollBack();
        }
    }

    private function ahora(string $fechaHora): DateTimeImmutable
    {
        return new DateTimeImmutable($fechaHora, new DateTimeZone('America/La_Paz'));
    }

    private function conteo(string $fecha, string $turno, ?int $codarqueo, ?int $codcaja, int $suc = self::SUC): int
    {
        $st = self::$pdo->prepare('INSERT INTO conteo_inicial_diario
            (codsucursal, codusuario, codarqueo, codcaja, turno, fechaconteo, total_productos, observaciones)
            VALUES (?, 1, ?, ?, ?, ?, 0, \'qa spec 002\')');
        $st->execute([$suc, $codarqueo, $codcaja, $turno, $fecha]);
        return (int) self::$pdo->lastInsertId();
    }

    private function id(?array $fila): ?int
    {
        return $fila === null ? null : (int) $fila['idconteo'];
    }

    public function test_E1_turno_noche_con_caja_nueva_puede_contar_aunque_haya_conteo_pasada_la_medianoche(): void
    {
        // Turno de la noche anterior contó a las 00:10 del mismo día de calendario.
        $this->conteo('2030-01-15 00:10:00', 'ULTRANOCHE', 990001, self::CAJA_NOCHE);

        $r = $this->svc->buscarConteoDelTurno(self::SUC, 990002, 'ULTRANOCHE', self::CAJA_NOCHE, $this->ahora('2030-01-15 22:30:00'));

        $this->assertNull($r, 'Una caja nueva (arqueo nuevo) debe poder contar');
    }

    public function test_E2_el_mismo_arqueo_no_cuenta_dos_veces(): void
    {
        $id = $this->conteo('2030-01-15 22:40:00', 'ULTRANOCHE', 990002, self::CAJA_NOCHE);

        $r = $this->svc->buscarConteoDelTurno(self::SUC, 990002, 'ULTRANOCHE', self::CAJA_NOCHE, $this->ahora('2030-01-16 03:00:00'));

        $this->assertSame($id, $this->id($r));
    }

    public function test_E2_mismo_arqueo_se_reconoce_aunque_hayan_pasado_mas_de_12_horas(): void
    {
        $id = $this->conteo('2030-01-15 08:00:00', 'ULTRATARDE', 990003, self::CAJA_TARDE);

        $r = $this->svc->buscarConteoDelTurno(self::SUC, 990003, 'ULTRATARDE', self::CAJA_TARDE, $this->ahora('2030-01-16 08:00:00'));

        $this->assertSame($id, $this->id($r));
    }

    public function test_E3_conteo_sin_arqueo_en_la_ventana_se_reconoce_y_se_vincula(): void
    {
        $id = $this->conteo('2030-01-15 22:05:00', 'ULTRANOCHE', null, null);

        $r = $this->svc->buscarConteoDelTurno(self::SUC, 990004, 'ULTRANOCHE', self::CAJA_NOCHE, $this->ahora('2030-01-15 22:30:00'));

        $this->assertSame($id, $this->id($r));
        $fila = self::$pdo->query("SELECT codarqueo, codcaja FROM conteo_inicial_diario WHERE idconteo = $id")->fetch(PDO::FETCH_ASSOC);
        $this->assertSame(990004, (int) $fila['codarqueo'], 'Debe vincular el conteo al arqueo');
        $this->assertSame(self::CAJA_NOCHE, (int) $fila['codcaja']);
    }

    public function test_E3_conteo_sin_arqueo_fuera_de_la_ventana_de_12_horas_no_se_reutiliza(): void
    {
        $id = $this->conteo('2030-01-15 09:00:00', 'ULTRANOCHE', null, null);

        $r = $this->svc->buscarConteoDelTurno(self::SUC, 990005, 'ULTRANOCHE', self::CAJA_NOCHE, $this->ahora('2030-01-15 22:30:00'));

        $this->assertNull($r);
        $fila = self::$pdo->query("SELECT codarqueo FROM conteo_inicial_diario WHERE idconteo = $id")->fetch(PDO::FETCH_ASSOC);
        $this->assertNull($fila['codarqueo'], 'No debe vincular un conteo fuera de la ventana');
    }

    public function test_conteo_de_otro_arqueo_del_mismo_turno_nunca_se_reutiliza_aunque_este_en_la_ventana(): void
    {
        $this->conteo('2030-01-15 21:00:00', 'ULTRANOCHE', 990006, self::CAJA_NOCHE);

        $r = $this->svc->buscarConteoDelTurno(self::SUC, 990007, 'ULTRANOCHE', self::CAJA_NOCHE, $this->ahora('2030-01-15 22:30:00'));

        $this->assertNull($r);
    }

    public function test_E4_el_conteo_del_turno_tarde_no_bloquea_al_turno_noche(): void
    {
        $this->conteo('2030-01-15 14:00:00', 'ULTRATARDE', null, self::CAJA_TARDE);

        $r = $this->svc->buscarConteoDelTurno(self::SUC, 0, 'ULTRANOCHE', self::CAJA_NOCHE, $this->ahora('2030-01-15 22:30:00'));

        $this->assertNull($r, 'Sin arqueo ya no se cae en "cualquier conteo de hoy de la sucursal"');
    }

    public function test_E4_el_conteo_de_otra_sucursal_no_bloquea(): void
    {
        $this->conteo('2030-01-15 22:10:00', 'ULTRANOCHE', null, self::CAJA_NOCHE, self::OTRA_SUC);

        $r = $this->svc->buscarConteoDelTurno(self::SUC, 0, 'ULTRANOCHE', self::CAJA_NOCHE, $this->ahora('2030-01-15 22:30:00'));

        $this->assertNull($r);
    }

    public function test_sin_arqueo_reconoce_el_conteo_del_mismo_turno_en_la_ventana(): void
    {
        $id = $this->conteo('2030-01-15 22:10:00', 'ULTRANOCHE', 990008, self::CAJA_NOCHE);

        $r = $this->svc->buscarConteoDelTurno(self::SUC, 0, 'ULTRANOCHE', 0, $this->ahora('2030-01-16 02:00:00'));

        $this->assertSame($id, $this->id($r));
    }

    public function test_sin_arqueo_el_turno_de_la_noche_anterior_no_bloquea(): void
    {
        $this->conteo('2030-01-15 00:10:00', 'ULTRANOCHE', null, self::CAJA_NOCHE);

        $r = $this->svc->buscarConteoDelTurno(self::SUC, 0, 'ULTRANOCHE', self::CAJA_NOCHE, $this->ahora('2030-01-15 22:30:00'));

        $this->assertNull($r);
    }

    public function test_misma_caja_cuenta_como_mismo_turno_aunque_el_nombre_difiera(): void
    {
        $id = $this->conteo('2030-01-15 22:10:00', 'TURNO NOCHE', null, self::CAJA_NOCHE);

        $r = $this->svc->buscarConteoDelTurno(self::SUC, 0, 'ULTRANOCHE', self::CAJA_NOCHE, $this->ahora('2030-01-15 23:00:00'));

        $this->assertSame($id, $this->id($r));
    }

    public function test_sin_arqueo_turno_ni_caja_devuelve_null(): void
    {
        $this->conteo('2030-01-15 22:10:00', 'ULTRANOCHE', null, self::CAJA_NOCHE);

        $r = $this->svc->buscarConteoDelTurno(self::SUC, 0, '', 0, $this->ahora('2030-01-15 23:00:00'));

        $this->assertNull($r);
    }

    public function test_varios_conteos_devuelve_el_mas_reciente(): void
    {
        $this->conteo('2030-01-15 22:05:00', 'ULTRANOCHE', null, null);
        $id2 = $this->conteo('2030-01-15 22:20:00', 'ULTRANOCHE', null, null);

        $r = $this->svc->buscarConteoDelTurno(self::SUC, 0, 'ULTRANOCHE', 0, $this->ahora('2030-01-15 23:00:00'));

        $this->assertSame($id2, $this->id($r));
    }

    public function test_turno_vacio_con_arqueo_toma_el_turno_de_la_caja_del_arqueo(): void
    {
        // Un arqueo real de la caja 6 (ULTRANOCHE) sin conteo vinculado en la copia local.
        $arq = (int) self::$pdo->query('SELECT a.codarqueo FROM arqueocaja a
            LEFT JOIN conteo_inicial_diario c ON c.codarqueo = a.codarqueo
            WHERE a.codcaja = ' . self::CAJA_NOCHE . ' AND c.idconteo IS NULL
            ORDER BY a.codarqueo DESC LIMIT 1')->fetchColumn();
        $this->assertGreaterThan(0, $arq, 'La copia local debe tener un arqueo de la caja 6 sin conteo');
        $id = $this->conteo('2030-01-15 22:05:00', 'ULTRANOCHE', null, null);

        $r = $this->svc->buscarConteoDelTurno(self::SUC, $arq, '', 0, $this->ahora('2030-01-15 22:30:00'));

        $this->assertSame($id, $this->id($r));
    }
}
