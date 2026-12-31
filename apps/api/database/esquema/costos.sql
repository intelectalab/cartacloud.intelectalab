ALTER TABLE recepcion
  ADD COLUMN tipo_comprobante TEXT NOT NULL,
  ADD CONSTRAINT ck_recepcion_comprobante CHECK (tipo_comprobante IN ('factura','boleta','sin_comprobante'));

ALTER TABLE recepcion_linea
  ADD COLUMN precio_unit_compra_cent BIGINT NOT NULL,
  ADD COLUMN igv_unit_compra_cent BIGINT NOT NULL,
  ADD COLUMN da_credito_fiscal BOOLEAN NOT NULL,
  ADD CONSTRAINT ck_recepcion_linea_cantidad CHECK (cantidad_compra_mil > 0),
  ADD CONSTRAINT ck_recepcion_linea_igv CHECK (igv_unit_compra_cent BETWEEN 0 AND precio_unit_compra_cent),
  ADD CONSTRAINT ck_recepcion_linea_costo CHECK (
    costo_unit_compra_cent = precio_unit_compra_cent - CASE WHEN da_credito_fiscal THEN igv_unit_compra_cent ELSE 0 END
  );
CREATE INDEX ix_recepcion_linea_insumo ON recepcion_linea (tenant_id, insumo_id, id);
CREATE INDEX ix_receta_linea_insumo ON receta_linea (tenant_id, insumo_id);

ALTER TABLE merma
  ADD COLUMN causa_texto TEXT,
  ADD CONSTRAINT ck_merma_causa_almacen CHECK (clase <> 'almacen' OR causa IN ('vencimiento','dano','robo','otro')),
  ADD CONSTRAINT ck_merma_detalle CHECK (clase <> 'almacen' OR causa <> 'otro' OR btrim(coalesce(causa_texto, '')) <> '');

ALTER TABLE inventario_fisico
  ADD COLUMN declarado_en TIMESTAMPTZ,
  ADD CONSTRAINT ck_inventario_declarado CHECK (estado <> 'cerrado' OR declarado_en IS NOT NULL);
CREATE UNIQUE INDEX ux_inventario_abierto ON inventario_fisico (tenant_id, almacen_id) WHERE estado = 'contando';

ALTER TABLE resumen_producto_dia
  ADD COLUMN cortesia_unidades_mil BIGINT NOT NULL DEFAULT 0,
  ADD COLUMN cortesia_costo_cent BIGINT NOT NULL DEFAULT 0;
