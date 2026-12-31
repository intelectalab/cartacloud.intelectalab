CREATE TABLE codigo_enlace (
  id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id      BIGINT NOT NULL REFERENCES empresa(id),
  caja_id        BIGINT NOT NULL,
  codigo_hash    CHAR(64) NOT NULL,
  creado_por     BIGINT NOT NULL,
  creado_en      TIMESTAMPTZ NOT NULL DEFAULT now(),
  vence_en       TIMESTAMPTZ NOT NULL,
  usado_en       TIMESTAMPTZ,
  anulado_en     TIMESTAMPTZ,
  dispositivo_id UUID,
  CONSTRAINT ck_codigo_enlace_usado CHECK ((usado_en IS NULL) = (dispositivo_id IS NULL)),
  UNIQUE (tenant_id, codigo_hash),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, caja_id) REFERENCES caja (tenant_id, id),
  FOREIGN KEY (tenant_id, creado_por) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, dispositivo_id) REFERENCES dispositivo (tenant_id, id)
);
CREATE UNIQUE INDEX ux_codigo_enlace_vigente ON codigo_enlace (tenant_id, caja_id) WHERE usado_en IS NULL AND anulado_en IS NULL;
ALTER TABLE codigo_enlace ENABLE ROW LEVEL SECURITY;
ALTER TABLE codigo_enlace FORCE ROW LEVEL SECURITY;
CREATE POLICY aislamiento_tenant ON codigo_enlace
  USING (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)
  WITH CHECK (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint);

ALTER TABLE traspaso_caja ALTER COLUMN dispositivo_entrante DROP NOT NULL;
CREATE UNIQUE INDEX ux_traspaso_en_espera ON traspaso_caja (tenant_id, caja_id) WHERE dispositivo_entrante IS NULL;

ALTER TABLE sincronizacion_log ADD COLUMN huella CHAR(64) NOT NULL;

ALTER TABLE venta
  ADD COLUMN anulado_turno_id UUID,
  ADD FOREIGN KEY (tenant_id, anulado_turno_id) REFERENCES turno_caja (tenant_id, id);

ALTER TABLE caja_movimiento ADD COLUMN venta_id UUID;

ALTER TABLE bandeja_revision
  DROP CONSTRAINT bandeja_revision_tipo_check,
  ADD CONSTRAINT bandeja_revision_tipo_check CHECK (tipo IN ('rechazo_sync','calculo_difiere','reloj_desfasado','tarjeta_regalo_sin_red','comprobante_rechazado','stock_negativo','sin_permiso','fuera_de_turno','numeracion_irregular'));
