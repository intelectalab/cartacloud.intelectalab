ALTER TABLE modificador_grupo ADD COLUMN activo BOOLEAN NOT NULL DEFAULT true;
ALTER TABLE producto_modificador_grupo ADD COLUMN activo BOOLEAN NOT NULL DEFAULT true;

ALTER TABLE precio
  ADD COLUMN anulado_en TIMESTAMPTZ,
  ADD COLUMN anulado_por BIGINT,
  ADD COLUMN anulado_motivo TEXT,
  ADD CONSTRAINT ck_precio_anulado CHECK ((anulado_en IS NULL) = (anulado_motivo IS NULL)),
  ADD FOREIGN KEY (tenant_id, anulado_por) REFERENCES usuario (tenant_id, id),
  DROP CONSTRAINT precio_tenant_id_lista_precio_id_producto_id_vigente_desde_key;
CREATE UNIQUE INDEX ux_precio_vigencia ON precio (tenant_id, lista_precio_id, producto_id, vigente_desde) WHERE anulado_en IS NULL;
