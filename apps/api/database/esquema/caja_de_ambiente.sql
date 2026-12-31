ALTER TABLE ambiente ADD COLUMN caja_id BIGINT NOT NULL;
ALTER TABLE ambiente ADD FOREIGN KEY (tenant_id, caja_id) REFERENCES caja (tenant_id, id);
CREATE INDEX ix_ambiente_caja ON ambiente (tenant_id, caja_id);
