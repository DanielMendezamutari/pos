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
