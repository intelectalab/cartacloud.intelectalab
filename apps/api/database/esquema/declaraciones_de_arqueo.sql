CREATE TABLE arqueo_declaracion (
  id              UUID PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  turno_id        UUID   NOT NULL,
  numero          SMALLINT NOT NULL CHECK (numero >= 1),
  declarado_por   BIGINT NOT NULL,
  declarado_en    TIMESTAMPTZ NOT NULL,
  autorizacion_id UUID,
  CONSTRAINT ck_arqueo_segunda_autorizada CHECK (numero = 1 OR autorizacion_id IS NOT NULL),
  CONSTRAINT ux_arqueo_declaracion UNIQUE (tenant_id, turno_id, numero),
  FOREIGN KEY (tenant_id, turno_id) REFERENCES turno_caja (tenant_id, id),
  FOREIGN KEY (tenant_id, declarado_por) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, autorizacion_id) REFERENCES autorizacion (tenant_id, id)
);

ALTER TABLE arqueo_detalle
  DROP CONSTRAINT arqueo_detalle_pkey,
  ADD COLUMN numero SMALLINT NOT NULL,
  ADD PRIMARY KEY (tenant_id, turno_id, numero, forma_pago),
  ADD FOREIGN KEY (tenant_id, turno_id, numero) REFERENCES arqueo_declaracion (tenant_id, turno_id, numero);

ALTER TABLE arqueo_declaracion ENABLE ROW LEVEL SECURITY;
ALTER TABLE arqueo_declaracion FORCE ROW LEVEL SECURITY;
CREATE POLICY aislamiento_tenant ON arqueo_declaracion
  USING (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)
  WITH CHECK (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint);
