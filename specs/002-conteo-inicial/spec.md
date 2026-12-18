# Spec 002 · Conteo inicial: rápido, por turno y con recuento

Estado: **Paso 1 implementado en local 2026-12-17** (PHPUnit 50/50, QA navegador 8/8) · Rama: `feat/002-conteo-inicial` · Fecha: 2026-12-17
Hallazgo de origen: `docs/hallazgos/2026-12-11-error-2006-auditoria.md`.

## Contexto (verificado)

- El modal de conteo de la cajera (`funciones.php` `CargaModalConteoInicial`) llama a
  `ConsultarProductosParaAuditoria`, que hace ~12 subconsultas por producto (> 25 s en Luján) y provoca
  el error 2006. **El formulario solo usa** `idproducto`, `codproducto`, `producto`, `nommarca`
  (el conteo es a ciegas). Al guardar, el stock se lee aparte (`RegistrarConteoInicialCajero`).
- "¿Ya contó este turno?" (`VerificarConteoInicialHoy` y `RegistrarConteoInicialCajero`) compara la
  **fecha de calendario** (`DATE(fechaconteo) = hoy`). El turno noche cruza la medianoche: en producción,
  ULTRANOCHE contó el 17/12 a las 00:10 (turno del 16); la noche del 17 el sistema encuentra ese conteo
  y responde "ya registrado". Además, sin arqueo ni turno cae en "cualquier conteo de hoy de la sucursal".
- Cada sucursal tiene una caja por turno (p. ej. 13 `ELITE TARDE`, 14 `ELITE NOCHE`); cada noche se abre un arqueo nuevo.

## Plan de la spec (aprobado por el dueño 2026-12-17)

| Paso | Qué |
|---|---|
| **1** | Modal de la cajera con consulta liviana + conteo por sesión de caja (turno noche) |
| 2 | Auditoría del administrador por lotes, mismos números (caracterización) |
| 3 | Conteo rápido: más vendidos (30 días) primero, Enter = siguiente, vacío + contador, borrador local |
| 4 | Pedir recuento: la cajera ve solo los productos marcados, con su número anterior, sin stock; intentos con historial |

Spec 003 (aparte): "Salió sin venta / a cuenta del personal", cobrado a **precio de venta**.

## Paso 1

### Historias

**H1 — El modal abre al instante.** Como cajera, quiero que el inventario inicial abra en menos de un segundo, sin error de conexión.
- E1: el modal lista los mismos productos, en el mismo orden y con los mismos datos visibles que hoy.
- E2: no ejecuta la consulta de auditoría.

**H2 — Cada turno cuenta su sesión.** Como cajera del turno noche, quiero poder contar cada noche aunque el turno anterior haya contado pasada la medianoche.
- E1: caja nueva (arqueo nuevo) ⇒ se puede contar, aunque exista un conteo del mismo turno con la misma fecha.
- E2: el mismo arqueo no puede contar dos veces.
- E3: si contó antes de abrir la caja (sin arqueo) y luego abre la caja en las 12 h siguientes, se reconoce ese conteo y se vincula al arqueo (como hoy).
- E4: el conteo de otro turno (o de otra sucursal) nunca bloquea.
- E5: el modal y el guardado usan la **misma** regla (no puede mostrar el formulario y luego decir "ya registrado").

### Requisitos (contratos)

Archivo nuevo `class/class.conteo_inicial.php`, clase `ConteoInicialService` (mismo patrón que `ConteoAjusteService`: recibe `PDO` o arma la conexión).

- **RF-01** `productosParaConteo(int $codsucursal): array`
  Filas con `idproducto`, `codproducto`, `producto`, `nommarca` de `productos` (LEFT JOIN `marcas`) de esa sucursal,
  `ORDER BY productos.producto ASC`. Una sola consulta, sin subconsultas. Mismo conjunto y orden que la consulta
  vieja (oráculo en la prueba).

- **RF-02** `buscarConteoDelTurno(int $codsucursal, int $codarqueo, string $turno, int $codcaja, DateTimeInterface $ahora): ?array`
  Devuelve la fila de `conteo_inicial_diario` (al menos `idconteo`, `fechaconteo`, `turno`, `codarqueo`) o `null`.
  1. Si `$turno === ''` y `$codarqueo > 0`: toma `turno` = `cajas.nomcaja` y `codcaja` del arqueo.
  2. "Mismo turno" = misma sucursal **y** (`turno` igual, o `codcaja` igual si `$codcaja > 0`).
  3. Ventana: `fechaconteo >= $ahora - 12 h` (calculado en PHP, hora de Bolivia; **no** `CURDATE()` ni `NOW()`).
  4. Con `$codarqueo > 0`:
     a. conteo con ese `codarqueo` ⇒ ese (sin ventana);
     b. si no, conteo del mismo turno en la ventana **sin arqueo** (`NULL` o 0) ⇒ ese, y se vincula
        (`UPDATE … SET codarqueo, codcaja`), como hace hoy;
     c. si no ⇒ `null`. Un conteo vinculado a **otro** arqueo nunca se reutiliza.
  5. Con `$codarqueo = 0`: conteo del mismo turno en la ventana ⇒ ese; si no ⇒ `null`.
  6. Sin arqueo, sin turno y sin caja ⇒ `null` (se elimina el "cualquier conteo de hoy de la sucursal").
  7. Si hay varios, el más reciente (`idconteo DESC`).

- **RF-03** Integración (solo estos puntos):
  - `funciones.php` `CargaModalConteoInicial`: usa `buscarConteoDelTurno(…, new DateTimeImmutable('now'))`
    en lugar de `VerificarConteoInicialHoy`, y `productosParaConteo` en lugar de `ConsultarProductosParaAuditoria`.
  - `class/class.php` `RegistrarConteoInicialCajero`: la validación de "ya existe" usa `buscarConteoDelTurno`
    (se quitan las dos consultas con `CURDATE()`); el resto del guardado no cambia.
  - `VerificarConteoInicialHoy` **no se toca** (la usa la auditoría del administrador por fecha).

### Decisiones

- **D1** El conteo pertenece a la sesión de caja (arqueo); la ventana de 12 h solo aplica sin arqueo o para vincular.
  Motivo: los turnos (tarde 13:46–22:04, noche 22:00–05:45 en producción) no caben en un día de calendario.
- **D2** Paso 1 no cambia números ni la auditoría del administrador (eso es el paso 2).
- **D3** La rareza de compras (solo cuenta compras con emisión ≤ inicio y recepción ≥ fin) se conserva en esta spec;
  queda como hallazgo aparte.

### Criterios de aceptación (pruebas)

- `tests/Db/ConteoInicialProductosTest.php` (RF-01): mismo conjunto/orden/datos que el oráculo en las 6 sucursales; < 0,5 s en Luján.
- `tests/Db/ConteoInicialTurnoTest.php` (RF-02, en transacción con `ROLLBACK`): E1–E4, vinculación, ventana de 12 h, otra sucursal.
- `tests/Seguridad/ConteoInicialIntegracionTest.php` (RF-03): el modal y el guardado ya no usan la consulta pesada ni `CURDATE()`.
- QA navegador: abrir el modal como cajera de Luján (< 1 s) y caso turno noche con conteo previo pasada la medianoche.
