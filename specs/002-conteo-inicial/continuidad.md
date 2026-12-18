# Continuidad · Spec 002

Estado: **Paso 1 TERMINADO en local** (2026-12-17) — falta desplegar. Pasos 2–4 pendientes.

## Paso 1 · modal liviano + conteo por sesión de caja

- Código (Codex): `class/class.conteo_inicial.php` (`ConteoInicialService`: `productosParaConteo`, `buscarConteoDelTurno`);
  `funciones.php` `CargaModalConteoInicial` y `class/class.php` `RegistrarConteoInicialCajero` lo usan. Encargo `codex/paso-1.md`.
- Pruebas (QA): `tests/Db/ConteoInicialProductosTest.php`, `tests/Db/ConteoInicialTurnoTest.php` (en transacción, fechas 2030),
  `tests/Seguridad/ConteoInicialIntegracionTest.php`.

| Evidencia | Resultado |
|---|---|
| PHPUnit completo (BD local `pos_joker`) | 50/50, 148 aserciones |
| Mismos productos/orden/datos que antes | 6/6 sucursales |
| QA navegador `qa/qa002-paso1.js` | 8/8 (modal Luján 0,18 s; servidor 40–90 ms; antes > 25 s) |
| Log de Apache | sin errores PHP |

### Cómo correr la QA
- Apache XAMPP como usuario en `127.0.0.1:8088` (config mínima: módulos authz_core, mime, log_config, env, headers,
  setenvif, unixd, dir, alias, rewrite, `libphp.so`; `<FilesMatch \.php$> SetHandler application/x-httpd-php`).
- Playwright fuera del repo; `NODE_PATH=<carpeta>/node_modules PW_CHROME=<chrome-headless-shell> node qa002-paso1.js <capturas>`.
  En SweetAlert v1 hay que esperar la animación antes de "Sí, Guardar".
- Cuenta `QACAJERO`/`QA2026` (sin caja propia: el script pasa arqueo y caja 14 `ELITE NOCHE`). El script borra los conteos que crea.

### Observaciones
- En el modal, `new ConteoInicialService()` abre una segunda conexión PDO (la de `Login` es protegida). Aceptado: solo al abrir el modal.
- Título fijo "(Turno Tarde - 2:00 PM)" en `pos.php:118` y `forventa.php:119` aunque se cuente el turno noche: preexistente, para el paso 3.
- Producción (17/12): ULTRANOCHE contó el 17/12 00:10; sin este paso, la noche del 17 queda bloqueada.

## Siguiente
1. Desplegar paso 1 (dueño: push/merge y `2-actualizar.sh`).
2. Paso 2: auditoría del administrador por lotes con caracterización.
