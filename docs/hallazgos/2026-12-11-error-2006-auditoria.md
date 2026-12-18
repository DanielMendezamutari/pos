# Hallazgo 2026-12-11 · Error 2006 al abrir "Inventario Inicial Diario"

## Síntoma

Al abrir el modal Inventario Inicial (turno tarde) la cajera ve:

```
Fatal error: Uncaught PDOException: SQLSTATE[HY000]: General error: 2006 MySQL server has gone away
in class/class.php:38780 … Login->ConsultarProductosParaAuditoria(6, '2026-12-11 00:0...', '2026-12-11 23:5...')
```

Llamada desde `funciones.php` (~línea 12855).

## Causa (verificada en producción, solo lectura)

1. `ConsultarProductosParaAuditoria` (`class/class.php:38636`) ejecuta, **por cada producto** (467),
   ~10 subconsultas correlacionadas sobre ventas, combos, compras, traspasos, bajas y conteos.
2. Esas tablas **no tienen índices** salvo `PRIMARY`: `detalleventas` (25k filas), `ventas` (10k),
   `combosxproductos`, `detallecompras`, `compras`, `detalletraspasos`.
3. Además usa `OR` en los joins (`dv.idproducto = p.idproducto OR dv.codproducto = p.codproducto`),
   lo que impide usar índices aunque existan.
4. Hosting CloudLinux (`cll-lve`) corta el proceso al pasar límites de recursos → PDO recibe 2006.

El WiFi del local **no** es la causa (PHP y MariaDB corren ambos en el hosting).

## Problema secundario

La excepción no se atrapa y se muestra cruda a la cajera, con rutas del servidor.

## Arreglo propuesto (spec 002)

- Índices en columnas de join/filtro (fuera de horario, con OK del dueño).
- Reescribir la consulta con agregados por lote (una pasada por tabla, `GROUP BY` producto).
- Prueba de caracterización: mismos números antes y después, sobre copia local de producción.
- Mensaje amigable (spec 001 ya lo cubre de forma global).

## Medición (2026-12-12, corrige una conclusión previa)

Copia de producción en local (MariaDB 10.4), `ConsultarProductosParaAuditoria(suc, '2026-12-11 00:00:00', '2026-12-11 23:59:59')`:

| Sucursal | Productos | Tiempo |
|---|---|---|
| 1 | 72 | 3,1 s |
| 2 | 85 | 7,7 s |
| 3 | 74 | 7,2 s |
| 4 | 69 | 1,5 s |
| 6 (Luján, la del error) | 87 | **> 25 s (cortada)** |

Una medición anterior (0,8 s) se hizo con un día **sin ventas**: era engañosa. Conclusión: **la consulta
es la causa principal**; el tiempo crece con las ventas del día y por eso falla en el turno tarde.
Los límites de CloudLinux solo la cortan antes.
