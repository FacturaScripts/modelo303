# Modelo 390 (resumen anual)

Es una regularización con `periodo = Y`. Se calcula con casillas propias del 390, no sumando los 303.

## Cómo es hoy

`Lib/Modelo390.php` (casillas de 2024 a 2026):

- Régimen general: mismo resumen que el 303 (`Modelo303::taxSummary()`) sobre todo el año, repartido por tipo de IVA con las tablas `DEV_*` y `DED_*`. Todo el deducible va como bienes y servicios corrientes.
- Resultado de la liquidación y de las liquidaciones: de las regularizaciones trimestrales o mensuales guardadas del ejercicio (`periodicResults()`).
- Volumen de operaciones y operaciones específicas: de partidas y facturas de venta. La casilla 110 (operaciones no sujetas por reglas de localización) es el espejo de la 120 del 303: se carga por líneas al 0 % con excepción `ES_68_70` de facturas sin operación especial, con sus descuentos globales. Si la factura entró en el resumen de IVA, revierte la base con `addMovimiento()` y la cuenta especial real de la partida al 0 % (700 y 99 con IVAREP, 105 con IVAREX). Con asiento usa su ejercicio y sus fechas, además de las exclusiones de `taxWhere()`; sin asiento usa las fechas de la factura. La 108 ya incluye la 110, así que reclasificar la base no cambia el volumen.
- Casillas manuales: 96, 106, 107 y 112.
- `ZERO_SQUARES_SINCE_2025`: casillas que desde 2025 el diseño exige a 0.
- `SECTIONS` define las filas de la pantalla y del resumen de la API.

**No** calcula prorrata, sectores diferenciados, régimen simplificado, criterio de caja ni otros regímenes especiales. La regularización anual no genera asiento (el de los periodos ya lo tiene).

## Por qué

Antes el 390 solo mostraba un resumen del 303 y descargaba un .303; en `f3fb68e` se hizo un modelo propio con su fichero.

## Al cambiarlo

Prueba con `Modelo390SquaresTest` y `Modelo390NoSujetasTest` (casilla 110, con base de datos). En `computeTotals()` hay una errata de las instrucciones de 2025 documentada en un comentario (casilla 646).
