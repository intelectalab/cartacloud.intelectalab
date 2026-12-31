CREATE TABLE nucleo.correo_conexion (
  id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  modo        TEXT NOT NULL CHECK (modo IN ('api','smtp')),
  secreto     TEXT,
  usuario     TEXT,
  puerto      INTEGER,
  remitente   TEXT NOT NULL,
  nombre      TEXT NOT NULL,
  creado_en   TIMESTAMPTZ NOT NULL DEFAULT now(),
  retirada_en TIMESTAMPTZ,
  CONSTRAINT ck_correo_conexion_retirada CHECK ((secreto IS NULL) = (retirada_en IS NOT NULL)),
  CONSTRAINT ck_correo_conexion_smtp CHECK ((modo = 'smtp') = (usuario IS NOT NULL) AND (modo = 'smtp') = (puerto IS NOT NULL))
);
CREATE UNIQUE INDEX ux_correo_conexion_vigente ON nucleo.correo_conexion ((true)) WHERE retirada_en IS NULL;

CREATE TABLE nucleo.correo_envio (
  id                 UUID PRIMARY KEY,
  clave              TEXT NOT NULL UNIQUE,
  tipo               TEXT NOT NULL,
  destino            TEXT NOT NULL,
  contenido          TEXT,
  estado             TEXT NOT NULL DEFAULT 'pendiente' CHECK (estado IN ('pendiente','enviando','enviado','fallido','incierto')),
  intentos           SMALLINT NOT NULL DEFAULT 0,
  motivo             TEXT,
  en_duda            BOOLEAN NOT NULL DEFAULT false,
  conexion_id        BIGINT REFERENCES nucleo.correo_conexion (id),
  proveedor_envio_id TEXT,
  proximo_intento_en TIMESTAMPTZ NOT NULL DEFAULT now(),
  vence_en           TIMESTAMPTZ NOT NULL,
  creado_en          TIMESTAMPTZ NOT NULL DEFAULT now(),
  terminado_en       TIMESTAMPTZ,
  CONSTRAINT ck_correo_envio_contenido CHECK ((contenido IS NULL) = (terminado_en IS NOT NULL)),
  CONSTRAINT ck_correo_envio_terminado CHECK ((estado IN ('enviado','fallido','incierto')) = (terminado_en IS NOT NULL))
);
CREATE INDEX ix_correo_envio_por_salir ON nucleo.correo_envio (proximo_intento_en) WHERE terminado_en IS NULL;
CREATE INDEX ix_correo_envio_reciente ON nucleo.correo_envio (creado_en DESC, id);
