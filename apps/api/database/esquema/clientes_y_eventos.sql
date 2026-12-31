ALTER TABLE cliente_direccion ADD COLUMN retirada_en TIMESTAMPTZ;
CREATE INDEX ix_cliente_direccion ON cliente_direccion (tenant_id, cliente_id);

ALTER TABLE tarjeta_regalo
  ADD COLUMN anulada_en TIMESTAMPTZ,
  ADD COLUMN anulada_por BIGINT,
  ADD COLUMN anulada_motivo TEXT,
  ADD CONSTRAINT ck_tarjeta_anulada CHECK ((anulada_en IS NULL) = (anulada_motivo IS NULL)),
  ADD FOREIGN KEY (tenant_id, anulada_por) REFERENCES usuario (tenant_id, id);

ALTER TABLE cotizacion
  ADD COLUMN codigo TEXT NOT NULL,
  ADD COLUMN duracion_horas INTEGER NOT NULL DEFAULT 5,
  ADD COLUMN valor_venta_cent BIGINT,
  ADD COLUMN creada_por BIGINT,
  ADD COLUMN creada_en TIMESTAMPTZ NOT NULL DEFAULT now(),
  ADD COLUMN enviada_en TIMESTAMPTZ,
  ADD COLUMN confirmada_en TIMESTAMPTZ,
  ADD COLUMN cerrada_en TIMESTAMPTZ,
  ADD COLUMN cancelada_en TIMESTAMPTZ,
  ADD COLUMN cancelada_motivo TEXT,
  ADD CONSTRAINT ck_cotizacion_duracion CHECK (duracion_horas BETWEEN 1 AND 72),
  ADD FOREIGN KEY (tenant_id, creada_por) REFERENCES usuario (tenant_id, id);
CREATE INDEX ix_cotizacion_fecha ON cotizacion (tenant_id, local_id, fecha_evento);
CREATE INDEX ix_cotizacion_cliente ON cotizacion (tenant_id, cliente_id) WHERE cliente_id IS NOT NULL;

ALTER TABLE cotizacion_linea
  ADD COLUMN afectacion_igv TEXT NOT NULL DEFAULT '10',
  ADD COLUMN sin_costo BOOLEAN NOT NULL DEFAULT false,
  ADD COLUMN retirada_en TIMESTAMPTZ,
  ADD CONSTRAINT ck_cotizacion_linea_afectacion CHECK (afectacion_igv IN ('10','20','30'));
CREATE INDEX ix_cotizacion_linea ON cotizacion_linea (tenant_id, cotizacion_id);

ALTER TABLE cotizacion_cargo ADD COLUMN retirado_en TIMESTAMPTZ;
CREATE INDEX ix_cotizacion_cargo ON cotizacion_cargo (tenant_id, cotizacion_id);

CREATE TABLE cotizacion_adelanto (
  id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  cotizacion_id    BIGINT NOT NULL,
  monto_cent       BIGINT NOT NULL,
  forma            TEXT NOT NULL,
  comprobante      TEXT,
  registrado_por   BIGINT NOT NULL,
  registrado_en    TIMESTAMPTZ NOT NULL DEFAULT now(),
  anulado_en       TIMESTAMPTZ,
  anulado_por      BIGINT,
  anulado_motivo   TEXT,
  CONSTRAINT ck_adelanto_monto CHECK (monto_cent > 0),
  CONSTRAINT ck_adelanto_forma CHECK (forma IN ('efectivo','tarjeta','yape','plin','transferencia')),
  CONSTRAINT ck_adelanto_anulado CHECK ((anulado_en IS NULL) = (anulado_motivo IS NULL)),
  FOREIGN KEY (tenant_id, cotizacion_id) REFERENCES cotizacion (tenant_id, id),
  FOREIGN KEY (tenant_id, registrado_por) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, anulado_por) REFERENCES usuario (tenant_id, id)
);
CREATE INDEX ix_cotizacion_adelanto ON cotizacion_adelanto (tenant_id, cotizacion_id);
ALTER TABLE cotizacion_adelanto ENABLE ROW LEVEL SECURITY;
ALTER TABLE cotizacion_adelanto FORCE ROW LEVEL SECURITY;
CREATE POLICY aislamiento_tenant ON cotizacion_adelanto
  USING (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)
  WITH CHECK (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint);

ALTER TABLE reserva
  ADD FOREIGN KEY (tenant_id, cliente_id) REFERENCES cliente (tenant_id, id),
  ADD FOREIGN KEY (tenant_id, cotizacion_id) REFERENCES cotizacion (tenant_id, id);
CREATE INDEX ix_reserva_ambiente ON reserva (tenant_id, ambiente_id, inicio) WHERE ambiente_id IS NOT NULL;
