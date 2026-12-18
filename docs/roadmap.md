# Hoja de ruta · POS para billares

Objetivo: que este POS sea el sistema completo del billar (mesas, tiempo, luces, consumo,
inventario, caja), instalado en local y sincronizado con la nube para compras y reportes.

| Fase | Spec | Qué | Estado |
|---|---|---|---|
| 0 | `specs/001-fase0-cimientos` | Docs SDD, `.env` por entorno, PHPUnit, errores amigables, BD local copia de prod | En producción (2026-12-17) |
| 1 | `specs/002-conteo-inicial` | Conteo inicial: modal rápido, turno noche, auditoría por lotes, conteo rápido, recuento | Paso 1 listo en local |
| 1b | `specs/003-cuentas-personal` | "Salió sin venta" en el conteo y cuenta del personal a precio de venta | Pendiente |
| 2 | `specs/004-mesas-luces` | Mesas, sesiones de tiempo, tarifas, abrir/cerrar mesa = luz on/off (drivers Sonoff R3/MiniR3/Shelly), cobro tiempo + consumo | Pendiente |
| 3 | `specs/005-servidor-local-sync` | Mini PC por cable en el local; mesas/luces/ventas funcionan sin internet; cola que sube ventas y cierres a la nube | Pendiente |
| 4 | `specs/006-ux-cajera` | Medir pasos por tarea (venta, cierre, conteo) y simplificar | Pendiente |
| Continuo | — | Sacar módulos de `class/class.php` con pruebas cada vez que se tocan | — |

## Decisiones de rumbo

- **Local-first para mesas y luces**: el WiFi del local está saturado y una mesa no puede quedar sin cobrar ni con la luz trabada.
- **Hablar directo con los relés** (protocolos en `docs/billar/integracion-luces.md`) en vez de depender del microservicio del tercero.
- **No reescribir todo**: strangler por módulo, con pruebas.
