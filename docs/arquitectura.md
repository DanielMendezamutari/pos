# Arquitectura actual (2026-12-11)

## Capas

```
Navegador (cajera, admin)  ── HTTP ──>  páginas *.php (raíz)
                                          │  AJAX
                                          ▼
                                     funciones.php  (arma HTML de modales y respuestas)
                                          │
                                          ▼
                                     class/class.php  (clase Login extends Db: TODO el negocio)
                                          │  PDO
                                          ▼
                                     class/classconexion.php (Db) ──> MariaDB
```

Otras piezas:

- `api/`: endpoints JSON (JWT en `api/jwt_helper.php`) para la app de comandas y sincronizaciones.
- `joker_comandas_app/`: app Flutter de meseras; `meseras/` es su build web.
- `whatsapp_bot/`: bot Node que envía reportes (corre en el hosting).
- `class/GeminiVisionAuditor.php`: IA de visión para fotos de auditoría.
- `fpdf/`, `reportepdf.php`: reportes PDF.

## Módulos de negocio principales

Ventas/POS, combos, productos e inventario, compras, traspasos entre sucursales, bajas,
arqueos de caja, **conteo inicial diario** (auditoría por turno), créditos, cotizaciones,
pedidos, comandas, reportes.

## Problemas estructurales

- `class/class.php`: ~40.000 líneas, una sola clase con ~350 métodos.
- `funciones.php`: ~14.000 líneas, mezcla HTML + SQL.
- Sin pruebas automáticas antes de la spec 001.
- Tablas transaccionales sin índices secundarios (ver `docs/hallazgos/2026-12-11-error-2006-auditoria.md`).
- Errores PHP visibles (`display_errors=1` en `class/class.php`).

## Estrategia

No reescribir de golpe. Patrón *strangler*: cada módulo que se toca sale a su propio archivo con
pruebas. Lo nuevo (mesas, luces) nace fuera de `class.php`.
