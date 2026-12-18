<?php
require_once __DIR__ . '/classconexion.php';

class ConteoInicialService extends Db
{
    public function __construct(?PDO $dbh = null)
    {
        if ($dbh === null) {
            parent::__construct();
        } else {
            $this->dbh = $dbh;
        }
    }

    public function productosParaConteo(int $codsucursal): array
    {
        $stmt = $this->dbh->prepare('SELECT productos.idproducto, productos.codproducto,
                productos.producto, marcas.nommarca
            FROM productos
            LEFT JOIN marcas ON productos.codmarca = marcas.codmarca
            WHERE productos.codsucursal = ?
            ORDER BY productos.producto ASC');
        $stmt->execute([$codsucursal]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function buscarConteoDelTurno(
        int $codsucursal,
        int $codarqueo,
        string $turno,
        int $codcaja,
        DateTimeInterface $ahora
    ): ?array {
        $select = 'SELECT c.*, u.nombres AS nomusuario
            FROM conteo_inicial_diario c
            LEFT JOIN usuarios u ON u.codigo = c.codusuario
            WHERE c.codsucursal = ?';
        $ultimo = ' ORDER BY c.idconteo DESC LIMIT 1';

        // El arqueo identifica la sesión incluso si ya pasaron más de 12 horas.
        if ($codarqueo > 0) {
            $stmt = $this->dbh->prepare($select . ' AND c.codarqueo = ?' . $ultimo);
            $stmt->execute([$codsucursal, $codarqueo]);
            $conteo = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($conteo) {
                return $conteo;
            }

            if ($turno === '') {
                $stmt = $this->dbh->prepare('SELECT a.codcaja, ca.nomcaja
                    FROM arqueocaja a
                    INNER JOIN cajas ca ON ca.codcaja = a.codcaja
                    WHERE a.codarqueo = ? AND ca.codsucursal = ?');
                $stmt->execute([$codarqueo, $codsucursal]);
                $caja = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($caja) {
                    $turno = $caja['nomcaja'];
                    $codcaja = (int) $caja['codcaja'];
                }
            }
        }

        if ($turno === '' && $codcaja <= 0) {
            return null;
        }

        $desde = (new DateTimeImmutable('@' . $ahora->getTimestamp()))
            ->setTimezone(new DateTimeZone('America/La_Paz'))
            ->modify('-12 hours')->format('Y-m-d H:i:s');
        $cajaId = $codcaja > 0 ? $codcaja : null;
        $sql = $select . ' AND c.fechaconteo >= ? AND (c.turno = ? OR c.codcaja = ?)';
        if ($codarqueo > 0) {
            $sql .= ' AND (c.codarqueo IS NULL OR c.codarqueo = 0)';
        }
        $stmt = $this->dbh->prepare($sql . $ultimo);
        $stmt->execute([$codsucursal, $desde, $turno !== '' ? $turno : null, $cajaId]);
        $conteo = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$conteo) {
            return null;
        }

        if ($codarqueo > 0) {
            // No sobrescribir un vínculo creado por otra solicitud durante la búsqueda.
            $stmt = $this->dbh->prepare('UPDATE conteo_inicial_diario SET codarqueo = ?, codcaja = ?
                WHERE idconteo = ? AND (codarqueo IS NULL OR codarqueo = 0)');
            $stmt->execute([$codarqueo, $cajaId, $conteo['idconteo']]);
            if ($stmt->rowCount() === 0) {
                $stmt = $this->dbh->prepare($select . ' AND c.codarqueo = ?' . $ultimo);
                $stmt->execute([$codsucursal, $codarqueo]);
                return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            $conteo['codarqueo'] = $codarqueo;
            $conteo['codcaja'] = $cajaId;
        }
        return $conteo;
    }
}
