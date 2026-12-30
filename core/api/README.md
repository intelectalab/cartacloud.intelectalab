# core/api

Reglas comunes de la API: errores, listas por cursor y operaciones repetidas.

La usan `core/` y `pos/`. No conoce al punto de venta: nada de `Pos\` se usa aquí.

Los errores se lanzan con `Problema`; no se devuelven como respuesta. Así todos tienen el mismo formato.
