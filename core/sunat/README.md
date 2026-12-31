# core/sunat

Arma, valida, firma y envía comprobantes electrónicos, y lee la respuesta de SUNAT. No decide numeración ni reglas del restaurante, y no guarda nada.

| Carpeta | Qué hace |
|---|---|
| `Documentos` | Factura, boleta, nota de crédito, resumen diario y comunicación de baja como datos planos |
| `Xml` | Los convierte a UBL y los valida con los esquemas de `esquemas/` |
| `Firma` | Abre el certificado, comprueba que sirva y firma |
| `Envio` | Empaqueta, envía con tiempo de espera, consulta el resultado y lee la constancia |

Quien lo usa implementa la cola y los reintentos. Fuentes y fechas en `docs/especificacion/06-comprobantes-sunat.md`.
