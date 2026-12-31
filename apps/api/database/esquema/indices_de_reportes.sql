CREATE INDEX ix_venta_anulada ON venta (tenant_id, anulado_en) WHERE anulado_en IS NOT NULL;
CREATE INDEX ix_item_anulacion_detalle ON item_anulacion (tenant_id, venta_detalle_id);
CREATE INDEX ix_comanda_venta ON comanda (tenant_id, venta_id);
