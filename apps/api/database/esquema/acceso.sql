CREATE SCHEMA nucleo;
CREATE SEQUENCE nucleo.tenant_seq;

CREATE TABLE nucleo.cuenta (
  id                       BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  correo                   TEXT NOT NULL,
  contrasena_hash          TEXT,
  segundo_factor_secreto   TEXT,
  segundo_factor_activo_en TIMESTAMPTZ,
  segundo_factor_paso      BIGINT NOT NULL DEFAULT 0,
  creado_en                TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX ux_cuenta_correo ON nucleo.cuenta (lower(correo));

CREATE TABLE nucleo.membresia (
  id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id      BIGINT NOT NULL,
  cuenta_id      BIGINT NOT NULL UNIQUE REFERENCES nucleo.cuenta (id),
  usuario_id     BIGINT NOT NULL,
  suspendida_en  TIMESTAMPTZ,
  creado_en      TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, usuario_id),
  FOREIGN KEY (tenant_id, usuario_id) REFERENCES public.usuario (tenant_id, id)
);

CREATE TABLE nucleo.sesion (
  id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  membresia_id   BIGINT NOT NULL REFERENCES nucleo.membresia (id),
  token_hash     CHAR(64) NOT NULL UNIQUE,
  creada_en      TIMESTAMPTZ NOT NULL DEFAULT now(),
  vence_en       TIMESTAMPTZ NOT NULL,
  cerrada_en     TIMESTAMPTZ
);
CREATE INDEX ix_sesion_abierta ON nucleo.sesion (membresia_id) WHERE cerrada_en IS NULL;

CREATE TABLE nucleo.enlace_de_acceso (
  id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  membresia_id   BIGINT NOT NULL REFERENCES nucleo.membresia (id),
  token_hash     CHAR(64) NOT NULL UNIQUE,
  creado_en      TIMESTAMPTZ NOT NULL DEFAULT now(),
  vence_en       TIMESTAMPTZ NOT NULL,
  usado_en       TIMESTAMPTZ,
  anulado_en     TIMESTAMPTZ
);
CREATE INDEX ix_enlace_vigente ON nucleo.enlace_de_acceso (membresia_id) WHERE usado_en IS NULL AND anulado_en IS NULL;
