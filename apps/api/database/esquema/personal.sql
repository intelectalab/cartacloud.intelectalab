CREATE TABLE costo_hora (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  usuario_id      BIGINT NOT NULL,
  costo_hora_cent BIGINT NOT NULL CHECK (costo_hora_cent >= 0),
  vigente_desde   TIMESTAMPTZ NOT NULL DEFAULT now(),
  registrado_por  BIGINT NOT NULL,
  FOREIGN KEY (tenant_id, usuario_id) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, registrado_por) REFERENCES usuario (tenant_id, id)
);
CREATE INDEX ix_costo_hora_vigencia ON costo_hora (tenant_id, usuario_id, vigente_desde);
ALTER TABLE costo_hora ENABLE ROW LEVEL SECURITY;
ALTER TABLE costo_hora FORCE ROW LEVEL SECURITY;
CREATE POLICY aislamiento_tenant ON costo_hora
  USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::bigint)
  WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::bigint);

ALTER TABLE turno_personal
  ADD COLUMN anulado_en TIMESTAMPTZ,
  ADD COLUMN anulado_por BIGINT,
  ADD COLUMN anulado_motivo TEXT,
  ADD CONSTRAINT ck_turno_personal_anulado CHECK (num_nulls(anulado_en, anulado_por, anulado_motivo) IN (0, 3)),
  ADD FOREIGN KEY (tenant_id, anulado_por) REFERENCES usuario (tenant_id, id);
CREATE INDEX ix_turno_personal_persona ON turno_personal (tenant_id, usuario_id, fecha);

ALTER TABLE marcacion
  ADD COLUMN registrada_por BIGINT,
  ADD COLUMN motivo TEXT,
  ADD COLUMN corrige_id UUID,
  ADD COLUMN anulada_en TIMESTAMPTZ,
  ADD COLUMN anulada_por BIGINT,
  ADD COLUMN anulada_motivo TEXT,
  ADD CONSTRAINT ck_marcacion_manual CHECK (num_nulls(registrada_por, motivo) IN (0, 2)),
  ADD CONSTRAINT ck_marcacion_anulada CHECK (num_nulls(anulada_en, anulada_por, anulada_motivo) IN (0, 3)),
  ADD CONSTRAINT ux_marcacion_tenant UNIQUE (tenant_id, id),
  ADD FOREIGN KEY (tenant_id, registrada_por) REFERENCES usuario (tenant_id, id),
  ADD FOREIGN KEY (tenant_id, anulada_por) REFERENCES usuario (tenant_id, id),
  ADD FOREIGN KEY (tenant_id, corrige_id) REFERENCES marcacion (tenant_id, id);

ALTER TABLE liquidacion_linea
  ADD COLUMN nombre TEXT NOT NULL,
  ADD COLUMN puesto TEXT;
CREATE INDEX ix_liquidacion_periodo ON liquidacion (tenant_id, local_id, tipo, desde);
