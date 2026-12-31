ALTER TABLE combo_componente
  ADD COLUMN orden INTEGER NOT NULL DEFAULT 0,
  ADD COLUMN retirado_en TIMESTAMPTZ,
  ADD CONSTRAINT ck_combo_componente_cantidad CHECK (cantidad_mil > 0);
CREATE INDEX ix_combo_componente_producto ON combo_componente (tenant_id, producto_id);

ALTER TABLE combo_sustituto ADD COLUMN retirado_en TIMESTAMPTZ;

ALTER TABLE modificador_insumo ADD COLUMN retirado_en TIMESTAMPTZ;

ALTER TABLE promocion
  ADD COLUMN requiere_cupon BOOLEAN NOT NULL DEFAULT false,
  ADD COLUMN usos_maximos INTEGER,
  ADD COLUMN usos_por_cliente INTEGER,
  ADD COLUMN creada_en TIMESTAMPTZ NOT NULL DEFAULT now(),
  ADD COLUMN archivada_en TIMESTAMPTZ,
  ADD CONSTRAINT ck_promocion_periodo CHECK (hasta IS NULL OR hasta > desde),
  ADD CONSTRAINT ck_promocion_limites CHECK (coalesce(usos_maximos, 1) > 0 AND coalesce(usos_por_cliente, 1) > 0);

ALTER TABLE cupon
  ADD COLUMN activo BOOLEAN NOT NULL DEFAULT true,
  ADD COLUMN creado_en TIMESTAMPTZ NOT NULL DEFAULT now(),
  ADD CONSTRAINT ux_cupon_tenant UNIQUE (tenant_id, id),
  ADD CONSTRAINT ck_cupon_usos CHECK (coalesce(usos_maximos, 1) > 0 AND usos >= 0);
CREATE INDEX ix_cupon_promocion ON cupon (tenant_id, promocion_id);

ALTER TABLE venta_promocion
  ADD COLUMN cupon_id BIGINT,
  ADD COLUMN nombre TEXT,
  ADD COLUMN lineas JSONB,
  ADD FOREIGN KEY (tenant_id, promocion_id) REFERENCES promocion (tenant_id, id),
  ADD FOREIGN KEY (tenant_id, cupon_id) REFERENCES cupon (tenant_id, id);
CREATE INDEX ix_venta_promocion ON venta_promocion (tenant_id, promocion_id);

ALTER TABLE programa_puntos
  ADD COLUMN canje TEXT,
  ADD CONSTRAINT ck_programa_puntos_canje CHECK (canje IN ('descuento','pago')),
  ADD CONSTRAINT ck_programa_puntos_valores CHECK (cent_por_punto > 0 AND valor_punto_cent > 0 AND coalesce(vence_meses, 1) > 0);

ALTER TABLE punto_movimiento
  ADD COLUMN monto_cent BIGINT,
  ADD COLUMN nota TEXT,
  ADD COLUMN registrado_por BIGINT,
  ADD COLUMN lineas JSONB,
  ADD FOREIGN KEY (tenant_id, registrado_por) REFERENCES usuario (tenant_id, id);
CREATE UNIQUE INDEX ux_punto_movimiento_venta ON punto_movimiento (tenant_id, venta_id, motivo) WHERE venta_id IS NOT NULL;

ALTER TABLE sugerencia_cruzada
  ADD COLUMN vigente BOOLEAN NOT NULL DEFAULT true,
  ADD COLUMN juntos INTEGER NOT NULL DEFAULT 0;

ALTER TABLE regla_maridaje
  ADD COLUMN activa BOOLEAN NOT NULL DEFAULT true,
  ADD CONSTRAINT ux_regla_maridaje_tenant UNIQUE (tenant_id, id),
  ADD CONSTRAINT ck_regla_maridaje_distintos CHECK (producto_id <> sugerir_producto_id);
CREATE UNIQUE INDEX ux_regla_maridaje_par ON regla_maridaje (tenant_id, producto_id, sugerir_producto_id) WHERE activa;

CREATE TABLE venta_detalle_componente (
  id                  UUID PRIMARY KEY,
  tenant_id           BIGINT NOT NULL REFERENCES empresa(id),
  venta_detalle_id    UUID NOT NULL,
  componente_id       BIGINT,
  producto_id         BIGINT NOT NULL,
  nombre              TEXT NOT NULL,
  cantidad_mil        INTEGER NOT NULL,
  recargo_cent        BIGINT NOT NULL DEFAULT 0,
  area_preparacion_id BIGINT,
  receta_version_id   BIGINT,
  costo_unit_mc       BIGINT NOT NULL DEFAULT 0,
  CONSTRAINT ux_venta_detalle_componente_tenant UNIQUE (tenant_id, id),
  CONSTRAINT ck_venta_detalle_componente CHECK (cantidad_mil > 0 AND recargo_cent >= 0),
  FOREIGN KEY (tenant_id, venta_detalle_id) REFERENCES venta_detalle (tenant_id, id),
  FOREIGN KEY (tenant_id, componente_id) REFERENCES combo_componente (tenant_id, id),
  FOREIGN KEY (tenant_id, producto_id) REFERENCES producto (tenant_id, id),
  FOREIGN KEY (tenant_id, area_preparacion_id) REFERENCES area_preparacion (tenant_id, id),
  FOREIGN KEY (tenant_id, receta_version_id) REFERENCES receta_version (tenant_id, id)
);
CREATE INDEX ix_venta_detalle_componente ON venta_detalle_componente (tenant_id, venta_detalle_id);

ALTER TABLE venta_detalle_modificador
  ADD COLUMN linea_componente_id UUID,
  ADD FOREIGN KEY (tenant_id, linea_componente_id) REFERENCES venta_detalle_componente (tenant_id, id);

CREATE TABLE sugerencia_mostrada (
  id                  UUID PRIMARY KEY,
  tenant_id           BIGINT NOT NULL REFERENCES empresa(id),
  local_id            BIGINT NOT NULL,
  venta_id            UUID NOT NULL,
  dia_operativo       DATE NOT NULL,
  producto_id         BIGINT NOT NULL,
  sugerir_producto_id BIGINT NOT NULL,
  fuente              TEXT NOT NULL,
  mostrada_en         TIMESTAMPTZ NOT NULL,
  aceptada            BOOLEAN NOT NULL,
  importe_cent        BIGINT NOT NULL DEFAULT 0,
  CONSTRAINT ck_sugerencia_mostrada_fuente CHECK (fuente IN ('regla','historial')),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, venta_id, dia_operativo) REFERENCES venta (tenant_id, id, dia_operativo),
  FOREIGN KEY (tenant_id, producto_id) REFERENCES producto (tenant_id, id),
  FOREIGN KEY (tenant_id, sugerir_producto_id) REFERENCES producto (tenant_id, id)
);
CREATE INDEX ix_sugerencia_mostrada ON sugerencia_mostrada (tenant_id, local_id, dia_operativo);

ALTER TABLE venta_detalle_componente ENABLE ROW LEVEL SECURITY;
ALTER TABLE venta_detalle_componente FORCE ROW LEVEL SECURITY;
CREATE POLICY aislamiento_tenant ON venta_detalle_componente
  USING (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)
  WITH CHECK (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint);
ALTER TABLE sugerencia_mostrada ENABLE ROW LEVEL SECURITY;
ALTER TABLE sugerencia_mostrada FORCE ROW LEVEL SECURITY;
CREATE POLICY aislamiento_tenant ON sugerencia_mostrada
  USING (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)
  WITH CHECK (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint);
