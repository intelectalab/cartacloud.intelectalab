ALTER TABLE local
  ADD COLUMN carta_publica BOOLEAN NOT NULL DEFAULT false,
  ADD COLUMN pide_en_mesa BOOLEAN NOT NULL DEFAULT false,
  ADD COLUMN pide_para_llevar BOOLEAN NOT NULL DEFAULT false,
  ADD COLUMN pide_delivery BOOLEAN NOT NULL DEFAULT false,
  ADD COLUMN pide_autopedido BOOLEAN NOT NULL DEFAULT false,
  ADD COLUMN recibe_reservas BOOLEAN NOT NULL DEFAULT false,
  ADD COLUMN usa_fila BOOLEAN NOT NULL DEFAULT false,
  ADD COLUMN delivery_minimo_cent BIGINT NOT NULL DEFAULT 0,
  ADD COLUMN reserva_desde TIME,
  ADD COLUMN reserva_hasta TIME,
  ADD COLUMN reserva_cada_min INTEGER NOT NULL DEFAULT 30,
  ADD COLUMN reserva_dura_min INTEGER NOT NULL DEFAULT 120,
  ADD COLUMN reserva_antes_min INTEGER NOT NULL DEFAULT 60,
  ADD COLUMN reserva_dias INTEGER NOT NULL DEFAULT 30,
  ADD COLUMN reserva_confirma_local BOOLEAN NOT NULL DEFAULT true,
  ADD CONSTRAINT ck_local_canales CHECK (
    delivery_minimo_cent >= 0 AND reserva_cada_min BETWEEN 15 AND 240 AND reserva_dura_min BETWEEN 30 AND 480
    AND reserva_antes_min BETWEEN 0 AND 10080 AND reserva_dias BETWEEN 1 AND 365
    AND (reserva_desde IS NULL) = (reserva_hasta IS NULL) AND (reserva_desde IS NULL OR reserva_desde <= reserva_hasta)
    AND (NOT recibe_reservas OR reserva_desde IS NOT NULL)
  );

ALTER TABLE zona_reparto
  ADD COLUMN activa BOOLEAN NOT NULL DEFAULT true,
  ADD CONSTRAINT ck_zona_reparto_costo CHECK (costo_cent >= 0);
CREATE INDEX ix_zona_reparto_local ON zona_reparto (tenant_id, local_id);

ALTER TABLE reserva
  ADD COLUMN seguimiento TEXT,
  ADD COLUMN nota TEXT,
  ADD COLUMN motivo TEXT,
  ADD COLUMN creado_en TIMESTAMPTZ NOT NULL DEFAULT now();
CREATE UNIQUE INDEX ux_reserva_seguimiento ON reserva (tenant_id, seguimiento);

ALTER TABLE fila_virtual
  ADD COLUMN seguimiento TEXT,
  ADD CONSTRAINT ck_fila_personas CHECK (personas >= 1),
  ADD CONSTRAINT ck_fila_resultado CHECK ((resuelto_en IS NULL) = (resultado IS NULL));
CREATE UNIQUE INDEX ux_fila_seguimiento ON fila_virtual (tenant_id, seguimiento);

CREATE TABLE enlace_publico (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  local_id        BIGINT NOT NULL,
  mesa_id         BIGINT,
  tipo            TEXT NOT NULL CHECK (tipo IN ('local','mesa','autopedido','listos')),
  codigo          TEXT NOT NULL,
  creado_en       TIMESTAMPTZ NOT NULL DEFAULT now(),
  retirado_en     TIMESTAMPTZ,
  retirado_por    BIGINT,
  retirado_motivo TEXT,
  CONSTRAINT ck_enlace_mesa CHECK ((tipo = 'mesa') = (mesa_id IS NOT NULL)),
  CONSTRAINT ck_enlace_retirado CHECK ((retirado_en IS NULL) = (retirado_motivo IS NULL)),
  UNIQUE (tenant_id, codigo),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, mesa_id) REFERENCES mesa (tenant_id, id),
  FOREIGN KEY (tenant_id, retirado_por) REFERENCES usuario (tenant_id, id)
);
CREATE UNIQUE INDEX ux_enlace_vigente ON enlace_publico (tenant_id, local_id, tipo, mesa_id) NULLS NOT DISTINCT WHERE retirado_en IS NULL;

CREATE TABLE pedido_en_linea (
  id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id           BIGINT NOT NULL REFERENCES empresa(id),
  local_id            BIGINT NOT NULL,
  dia_operativo       DATE NOT NULL,
  numero              INTEGER NOT NULL,
  canal               TEXT NOT NULL CHECK (canal IN ('qr_mesa','para_llevar','delivery','kiosco')),
  mesa_id             BIGINT,
  estado              TEXT NOT NULL CHECK (estado IN ('por_confirmar','recibido','en_cocina','listo','en_camino','entregado','rechazado','cancelado')),
  seguimiento         TEXT NOT NULL,
  nombre              TEXT,
  telefono            TEXT,
  zona_id             BIGINT,
  zona_nombre         TEXT,
  direccion           TEXT,
  referencia          TEXT,
  nota                TEXT,
  para_llevar         BOOLEAN NOT NULL DEFAULT false,
  forma_de_pago       TEXT NOT NULL CHECK (forma_de_pago IN ('al_recibir','en_caja')),
  bolsas              INTEGER NOT NULL DEFAULT 0 CHECK (bolsas BETWEEN 0 AND 20),
  consumo_cent        BIGINT NOT NULL CHECK (consumo_cent >= 0),
  igv_cent            BIGINT NOT NULL CHECK (igv_cent >= 0),
  icbper_cent         BIGINT NOT NULL DEFAULT 0 CHECK (icbper_cent >= 0),
  envio_cent          BIGINT NOT NULL DEFAULT 0 CHECK (envio_cent >= 0),
  total_cent          BIGINT NOT NULL,
  repartidor_id       BIGINT,
  venta_id            UUID,
  venta_dia_operativo DATE,
  motivo              TEXT,
  creado_en           TIMESTAMPTZ NOT NULL DEFAULT now(),
  estado_desde        TIMESTAMPTZ NOT NULL DEFAULT now(),
  CONSTRAINT ck_pedido_en_linea_mesa CHECK ((canal = 'qr_mesa') = (mesa_id IS NOT NULL)),
  CONSTRAINT ck_pedido_en_linea_entrega CHECK (canal <> 'delivery' OR (zona_nombre IS NOT NULL AND direccion IS NOT NULL)),
  CONSTRAINT ck_pedido_en_linea_total CHECK (total_cent = consumo_cent + icbper_cent + envio_cent),
  CONSTRAINT ck_pedido_en_linea_motivo CHECK (estado NOT IN ('rechazado','cancelado') OR motivo IS NOT NULL),
  CONSTRAINT ck_pedido_en_linea_venta CHECK ((venta_id IS NULL) = (venta_dia_operativo IS NULL)),
  UNIQUE (tenant_id, id),
  UNIQUE (tenant_id, seguimiento),
  UNIQUE (tenant_id, local_id, dia_operativo, numero),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, mesa_id) REFERENCES mesa (tenant_id, id),
  FOREIGN KEY (tenant_id, zona_id) REFERENCES zona_reparto (tenant_id, id),
  FOREIGN KEY (tenant_id, repartidor_id) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, venta_id, venta_dia_operativo) REFERENCES venta (tenant_id, id, dia_operativo)
);
CREATE INDEX ix_pedido_en_linea_local ON pedido_en_linea (tenant_id, local_id, creado_en, id);
CREATE INDEX ix_pedido_en_linea_venta ON pedido_en_linea (tenant_id, venta_id) WHERE venta_id IS NOT NULL;

CREATE TABLE pedido_en_linea_detalle (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  pedido_id       UUID NOT NULL,
  producto_id     BIGINT NOT NULL,
  nombre          TEXT NOT NULL,
  cantidad_mil    INTEGER NOT NULL CHECK (cantidad_mil > 0),
  precio_unit_cent BIGINT NOT NULL CHECK (precio_unit_cent >= 0),
  afectacion_igv  TEXT NOT NULL CHECK (afectacion_igv IN ('10','20','30')),
  tasa_bp         INTEGER NOT NULL CHECK (tasa_bp >= 0),
  igv_cent        BIGINT NOT NULL CHECK (igv_cent >= 0),
  total_cent      BIGINT NOT NULL CHECK (total_cent >= 0),
  opciones        JSONB NOT NULL DEFAULT '[]',
  nota            TEXT,
  FOREIGN KEY (tenant_id, pedido_id) REFERENCES pedido_en_linea (tenant_id, id),
  FOREIGN KEY (tenant_id, producto_id) REFERENCES producto (tenant_id, id)
);
CREATE INDEX ix_pedido_en_linea_detalle ON pedido_en_linea_detalle (tenant_id, pedido_id);

DO $$
DECLARE tabla TEXT;
BEGIN
  FOREACH tabla IN ARRAY ARRAY['enlace_publico', 'pedido_en_linea', 'pedido_en_linea_detalle'] LOOP
    EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY', tabla);
    EXECUTE format('ALTER TABLE %I FORCE ROW LEVEL SECURITY', tabla);
    EXECUTE format($p$CREATE POLICY aislamiento_tenant ON %I
                    USING (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)
                    WITH CHECK (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)$p$, tabla);
  END LOOP;
END $$;
