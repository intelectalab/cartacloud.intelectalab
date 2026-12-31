ALTER TABLE nodo_local
  ADD COLUMN registrado_en TIMESTAMPTZ NOT NULL DEFAULT now(),
  ADD COLUMN registrado_por BIGINT,
  ADD COLUMN revocado_motivo TEXT,
  ADD COLUMN impresoras JSONB NOT NULL DEFAULT '[]',
  ADD COLUMN impresoras_del_sistema JSONB NOT NULL DEFAULT '[]',
  ADD UNIQUE (tenant_id, id),
  ADD FOREIGN KEY (tenant_id, registrado_por) REFERENCES usuario (tenant_id, id);

CREATE TABLE nodo_codigo (
  id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id   BIGINT NOT NULL REFERENCES empresa(id),
  local_id    BIGINT NOT NULL,
  codigo_hash CHAR(64) NOT NULL,
  creado_por  BIGINT NOT NULL,
  creado_en   TIMESTAMPTZ NOT NULL DEFAULT now(),
  vence_en    TIMESTAMPTZ NOT NULL,
  usado_en    TIMESTAMPTZ,
  anulado_en  TIMESTAMPTZ,
  nodo_id     UUID,
  CONSTRAINT ck_nodo_codigo_usado CHECK ((usado_en IS NULL) = (nodo_id IS NULL)),
  UNIQUE (tenant_id, codigo_hash),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, creado_por) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, nodo_id) REFERENCES nodo_local (tenant_id, id)
);
CREATE UNIQUE INDEX ux_nodo_codigo_vigente ON nodo_codigo (tenant_id, local_id) WHERE usado_en IS NULL AND anulado_en IS NULL;

ALTER TABLE impresora
  ALTER COLUMN ip DROP NOT NULL,
  ADD COLUMN conexion TEXT NOT NULL DEFAULT 'red' CHECK (conexion IN ('red','sistema')),
  ADD COLUMN nombre_sistema TEXT,
  ADD CONSTRAINT ck_impresora_conexion CHECK (CASE conexion WHEN 'red' THEN ip IS NOT NULL ELSE nombre_sistema IS NOT NULL END);

CREATE TABLE nodo_orden (
  id           UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id    BIGINT NOT NULL REFERENCES empresa(id),
  nodo_id      UUID NOT NULL,
  impresora_id BIGINT NOT NULL,
  tipo         TEXT NOT NULL CHECK (tipo IN ('probar_impresora')),
  pedida_por   BIGINT NOT NULL,
  pedida_en    TIMESTAMPTZ NOT NULL DEFAULT now(),
  estado       TEXT CHECK (estado IN ('impreso','error','incierto')),
  detalle      TEXT,
  resuelta_en  TIMESTAMPTZ,
  CONSTRAINT ck_nodo_orden_resuelta CHECK ((estado IS NULL) = (resuelta_en IS NULL)),
  FOREIGN KEY (tenant_id, nodo_id) REFERENCES nodo_local (tenant_id, id),
  FOREIGN KEY (tenant_id, impresora_id) REFERENCES impresora (tenant_id, id),
  FOREIGN KEY (tenant_id, pedida_por) REFERENCES usuario (tenant_id, id)
);
CREATE INDEX ix_nodo_orden_impresora ON nodo_orden (tenant_id, impresora_id, pedida_en);
CREATE INDEX ix_nodo_orden_pendiente ON nodo_orden (tenant_id, nodo_id, pedida_en) WHERE estado IS NULL;

ALTER TABLE comanda
  ADD COLUMN recibida_en TIMESTAMPTZ,
  ADD COLUMN en_preparacion_en TIMESTAMPTZ;

ALTER TABLE comanda_impresion ADD COLUMN trabajo_id UUID;
CREATE UNIQUE INDEX ux_comanda_impresion_trabajo ON comanda_impresion (tenant_id, trabajo_id, intento);

DO $$
DECLARE tabla TEXT;
BEGIN
  FOREACH tabla IN ARRAY ARRAY['nodo_codigo', 'nodo_orden'] LOOP
    EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY', tabla);
    EXECUTE format('ALTER TABLE %I FORCE ROW LEVEL SECURITY', tabla);
    EXECUTE format($p$CREATE POLICY aislamiento_tenant ON %I
                    USING (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)
                    WITH CHECK (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)$p$, tabla);
  END LOOP;
END $$;
