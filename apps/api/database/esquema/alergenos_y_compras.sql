ALTER TABLE insumo_alergeno ADD COLUMN activo BOOLEAN NOT NULL DEFAULT true;

CREATE INDEX ix_recepcion_almacen ON recepcion (tenant_id, almacen_id, recibido_en, id);
