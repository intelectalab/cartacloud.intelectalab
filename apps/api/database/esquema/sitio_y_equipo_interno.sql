CREATE TABLE nucleo.operador (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  cuenta_id     BIGINT NOT NULL UNIQUE REFERENCES nucleo.cuenta (id),
  nombre        TEXT NOT NULL,
  suspendido_en TIMESTAMPTZ,
  creado_en     TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE nucleo.operador_sesion (
  id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  operador_id BIGINT NOT NULL REFERENCES nucleo.operador (id),
  token_hash  CHAR(64) NOT NULL UNIQUE,
  creada_en   TIMESTAMPTZ NOT NULL DEFAULT now(),
  vence_en    TIMESTAMPTZ NOT NULL,
  cerrada_en  TIMESTAMPTZ
);

CREATE TABLE nucleo.operador_enlace (
  id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  operador_id BIGINT NOT NULL REFERENCES nucleo.operador (id),
  token_hash  CHAR(64) NOT NULL UNIQUE,
  creado_en   TIMESTAMPTZ NOT NULL DEFAULT now(),
  vence_en    TIMESTAMPTZ NOT NULL,
  usado_en    TIMESTAMPTZ,
  anulado_en  TIMESTAMPTZ
);

CREATE TABLE sitio_documento (
  id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tipo         TEXT NOT NULL CHECK (tipo IN ('ajustes','pagina','articulo')),
  ruta         TEXT NOT NULL,
  titulo       TEXT NOT NULL,
  borrador     JSONB NOT NULL,
  publicado    JSONB,
  publicado_en TIMESTAMPTZ,
  archivado_en TIMESTAMPTZ,
  cambiado_en  TIMESTAMPTZ NOT NULL DEFAULT now(),
  creado_en    TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (tipo, ruta),
  CHECK ((publicado IS NULL) = (publicado_en IS NULL)),
  CHECK (archivado_en IS NULL OR publicado IS NULL)
);

CREATE TABLE sitio_cambio (
  id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  documento_id BIGINT NOT NULL REFERENCES sitio_documento (id),
  operador_id  BIGINT REFERENCES nucleo.operador (id),
  accion       TEXT NOT NULL CHECK (accion IN ('crear','guardar','publicar','retirar','archivar','recuperar')),
  motivo       TEXT CHECK (accion <> 'archivar' OR motivo IS NOT NULL),
  contenido    JSONB,
  creado_en    TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX ix_sitio_cambio ON sitio_cambio (documento_id, id DESC);

ALTER TABLE prospecto ENABLE ROW LEVEL SECURITY;
CREATE POLICY recibir ON prospecto FOR INSERT WITH CHECK (true);
CREATE POLICY equipo_lee ON prospecto FOR SELECT USING (current_setting('app.equipo_interno', true) = 'si');
CREATE POLICY equipo_cambia ON prospecto FOR UPDATE USING (current_setting('app.equipo_interno', true) = 'si');

ALTER TABLE prospecto_nota ENABLE ROW LEVEL SECURITY;
CREATE POLICY equipo ON prospecto_nota USING (current_setting('app.equipo_interno', true) = 'si');

ALTER TABLE sitio_documento ENABLE ROW LEVEL SECURITY;
CREATE POLICY publico_lee ON sitio_documento FOR SELECT USING (publicado IS NOT NULL);
CREATE POLICY equipo ON sitio_documento USING (current_setting('app.equipo_interno', true) = 'si');

ALTER TABLE sitio_cambio ENABLE ROW LEVEL SECURITY;
CREATE POLICY equipo ON sitio_cambio USING (current_setting('app.equipo_interno', true) = 'si');

ALTER TABLE prospecto DROP CONSTRAINT prospecto_plan_interes_check;
