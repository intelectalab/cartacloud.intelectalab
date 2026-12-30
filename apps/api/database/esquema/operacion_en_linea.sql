CREATE TABLE operacion_en_linea (
  id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id    BIGINT NOT NULL REFERENCES empresa(id),
  clave        UUID   NOT NULL,
  usuario_id   BIGINT,
  huella       CHAR(64) NOT NULL,
  estado_http  SMALLINT CHECK (estado_http BETWEEN 200 AND 299),
  respuesta    TEXT,
  creado_en    TIMESTAMPTZ NOT NULL DEFAULT now(),
  respuesta_borrada_en TIMESTAMPTZ,
  CONSTRAINT ux_operacion_en_linea UNIQUE (tenant_id, clave),
  FOREIGN KEY (tenant_id, usuario_id) REFERENCES usuario (tenant_id, id)
);
CREATE INDEX ix_operacion_por_vaciar ON operacion_en_linea (tenant_id, creado_en) WHERE respuesta_borrada_en IS NULL;

ALTER TABLE operacion_en_linea ENABLE ROW LEVEL SECURITY;
ALTER TABLE operacion_en_linea FORCE ROW LEVEL SECURITY;
CREATE POLICY aislamiento_tenant ON operacion_en_linea
  USING (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)
  WITH CHECK (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint);
