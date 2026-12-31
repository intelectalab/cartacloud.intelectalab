ALTER TABLE empresa
  ADD COLUMN alerta_precio_bp INTEGER NOT NULL DEFAULT 1000,
  ADD CONSTRAINT ck_empresa_alerta_precio CHECK (alerta_precio_bp BETWEEN 0 AND 10000);
