ALTER TABLE codigo_enlace
  ALTER COLUMN caja_id DROP NOT NULL,
  ADD COLUMN local_id BIGINT,
  ADD COLUMN modo TEXT NOT NULL DEFAULT 'caja' CHECK (modo IN ('caja','mozo','cocina')),
  ADD CONSTRAINT ck_codigo_enlace_lugar CHECK (num_nonnulls(caja_id, local_id) = 1 AND (modo = 'caja') = (caja_id IS NOT NULL)),
  ADD FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id);

ALTER TABLE venta_detalle ADD COLUMN cortesia_causa TEXT;

CREATE INDEX ix_venta_pedido ON venta (tenant_id, caja_id, dia_operativo) WHERE numero_pedido IS NOT NULL;
