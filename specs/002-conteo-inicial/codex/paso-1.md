# Encargo para Codex · Spec 002 paso 1: modal liviano + conteo por turno

## Dónde trabajas
- `/Applications/XAMPP/xamppfiles/htdocs/pos`, rama `feat/002-conteo-inicial`.
- Lee `AGENTS.md` y `specs/002-conteo-inicial/spec.md` (sección "Paso 1": RF-01, RF-02, RF-03, D1).

## Qué construir
1. **Archivo nuevo** `class/class.conteo_inicial.php`, clase `ConteoInicialService`.
   - Constructor como `class/class.conteo_ajustes.php` (`ConteoAjusteService`): recibe `PDO` o arma la conexión desde `Db`.
   - `productosParaConteo(int $codsucursal): array` (RF-01): una consulta, `productos` LEFT JOIN `marcas`, `ORDER BY productos.producto ASC`, devuelve `idproducto, codproducto, producto, nommarca` (FETCH_ASSOC).
   - `buscarConteoDelTurno(int $codsucursal, int $codarqueo, string $turno, int $codcaja, DateTimeInterface $ahora): ?array` (RF-02, reglas 1–7 al pie de la letra).
     - La ventana de 12 h se calcula en PHP desde `$ahora` y se pasa como parámetro (`Y-m-d H:i:s`). Nada de `CURDATE()`, `NOW()` ni `DATE(fechaconteo)`.
     - Devuelve `conteo_inicial_diario.*` + `usuarios.nombres AS nomusuario` (LEFT JOIN), como `VerificarConteoInicialHoy`.
     - La vinculación (regla 4b) es un `UPDATE` simple; **no** abras ni cierres transacciones (las pruebas corren dentro de una).
     - "Sin arqueo" = `codarqueo IS NULL OR codarqueo = 0`.
2. **Integración (RF-03), solo esto:**
   - `funciones.php`: `require_once("class/class.conteo_inicial.php");` junto a los otros `require_once` del inicio.
   - Bloque `CargaModalConteoInicial`: reemplaza `$login->VerificarConteoInicialHoy($codsucursal, null, $codarqueo, $turno)` por el servicio con `new DateTimeImmutable('now')`, y `$login->ConsultarProductosParaAuditoria(...)` por `productosParaConteo($codsucursal)`. El HTML no cambia.
   - `class/class.php` `RegistrarConteoInicialCajero`: reemplaza las dos consultas de "ya existe" (`$sqlCheck` por arqueo y `$sqlCheckTurno` con `CURDATE()`, incluida su vinculación) por `buscarConteoDelTurno($codsucursal, $codarqueo, $turno, $codcaja, new DateTimeImmutable('now'))`, usando `$this->dbh`. El mensaje de "ya se encuentra registrado" y el resto del guardado quedan igual. Agrega el `require_once` del servicio arriba en `class/class.php` si hace falta (sin romper otros includes).
   - **No toques** `VerificarConteoInicialHoy`, `ConsultarProductosParaAuditoria` ni el bloque `BuscaProductosAuditoria`.

## Reglas
- PHP 7.4+ (sin `match`, enums, `readonly`), sentencias preparadas, sin dependencias nuevas.
- No modifiques `tests/`. Sin commit ni push.

## Pruebas
```sh
vendor/bin/phpunit --filter ConteoInicial   # 27 pruebas; requieren MySQL local (pos_joker) encendido
vendor/bin/phpunit                          # todo en verde
php -l class/class.conteo_inicial.php && php -l class/class.php && php -l funciones.php
```
