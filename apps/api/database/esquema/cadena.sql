ALTER TABLE checklist_plantilla
  ADD COLUMN activa BOOLEAN NOT NULL DEFAULT true,
  ADD COLUMN creada_en TIMESTAMPTZ NOT NULL DEFAULT now();
CREATE INDEX ix_checklist_plantilla ON checklist_plantilla (tenant_id, nombre);

ALTER TABLE checklist_item
  ADD COLUMN retirado_en TIMESTAMPTZ,
  ADD CONSTRAINT ck_checklist_item_peso CHECK (peso BETWEEN 1 AND 100);
CREATE INDEX ix_checklist_item ON checklist_item (tenant_id, plantilla_id) WHERE retirado_en IS NULL;

ALTER TABLE checklist_ejecucion
  ADD COLUMN items JSONB NOT NULL DEFAULT '[]',
  ADD COLUMN firmado_por BIGINT,
  ADD COLUMN anulada_en TIMESTAMPTZ,
  ADD COLUMN anulada_por BIGINT,
  ADD COLUMN anulada_motivo TEXT,
  ADD CONSTRAINT ck_checklist_firmado CHECK ((firmado_en IS NULL) = (firmado_por IS NULL)),
  ADD CONSTRAINT ck_checklist_anulada CHECK ((anulada_en IS NULL) = (anulada_motivo IS NULL) AND (anulada_en IS NULL OR firmado_en IS NULL)),
  ADD CONSTRAINT ck_checklist_puntaje CHECK (puntaje_bp BETWEEN 0 AND 10000),
  ADD FOREIGN KEY (tenant_id, firmado_por) REFERENCES usuario (tenant_id, id),
  ADD FOREIGN KEY (tenant_id, anulada_por) REFERENCES usuario (tenant_id, id);
CREATE INDEX ix_checklist_ejecucion ON checklist_ejecucion (tenant_id, local_id, iniciado_en);
CREATE UNIQUE INDEX ux_checklist_en_curso ON checklist_ejecucion (tenant_id, local_id, plantilla_id) WHERE firmado_en IS NULL AND anulada_en IS NULL;

ALTER TABLE checklist_respuesta
  ADD COLUMN respondido_por BIGINT,
  ADD COLUMN respondido_en TIMESTAMPTZ NOT NULL DEFAULT now(),
  ADD FOREIGN KEY (tenant_id, respondido_por) REFERENCES usuario (tenant_id, id);

ALTER TABLE incidencia
  ADD COLUMN item_id BIGINT,
  ADD COLUMN atendida_por BIGINT,
  ADD COLUMN resuelta_en TIMESTAMPTZ,
  ADD COLUMN solucion TEXT,
  ADD CONSTRAINT ck_incidencia_resuelta CHECK ((estado = 'resuelta') = (resuelta_en IS NOT NULL) AND (resuelta_en IS NULL OR solucion IS NOT NULL)),
  ADD UNIQUE (tenant_id, id),
  ADD FOREIGN KEY (tenant_id, item_id) REFERENCES checklist_item (tenant_id, id),
  ADD FOREIGN KEY (tenant_id, atendida_por) REFERENCES usuario (tenant_id, id);
CREATE INDEX ix_incidencia_local ON incidencia (tenant_id, local_id, creado_en);

ALTER TABLE area_preparacion
  ADD COLUMN copiada_de_id BIGINT,
  ADD FOREIGN KEY (tenant_id, copiada_de_id) REFERENCES area_preparacion (tenant_id, id);

ALTER TABLE red_franquicia
  ADD COLUMN nombre TEXT NOT NULL,
  ADD COLUMN ruc CHAR(11) NOT NULL,
  ADD COLUMN razon_social TEXT NOT NULL,
  ADD COLUMN terminada_en TIMESTAMPTZ,
  ADD COLUMN terminada_motivo TEXT,
  ADD CONSTRAINT ck_red_porcentajes CHECK (regalia_bp BETWEEN 0 AND 10000 AND marketing_bp BETWEEN 0 AND 10000),
  ADD CONSTRAINT ck_red_otra_empresa CHECK (franquiciado_empresa_id <> tenant_id),
  ADD CONSTRAINT ck_red_terminada CHECK ((terminada_en IS NULL) = (terminada_motivo IS NULL)),
  ADD UNIQUE (tenant_id, id);

CREATE TABLE franquicia_invitacion (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id     BIGINT NOT NULL REFERENCES empresa(id),
  nombre        TEXT NOT NULL,
  ruc           CHAR(11) NOT NULL,
  regalia_bp    INTEGER NOT NULL,
  marketing_bp  INTEGER NOT NULL DEFAULT 0,
  desde         DATE NOT NULL,
  codigo_hash   TEXT NOT NULL,
  creada_por    BIGINT NOT NULL,
  creada_en     TIMESTAMPTZ NOT NULL DEFAULT now(),
  vence_en      TIMESTAMPTZ NOT NULL,
  aceptada_en   TIMESTAMPTZ,
  anulada_en    TIMESTAMPTZ,
  CONSTRAINT ck_invitacion_porcentajes CHECK (regalia_bp BETWEEN 0 AND 10000 AND marketing_bp BETWEEN 0 AND 10000),
  UNIQUE (tenant_id, codigo_hash),
  FOREIGN KEY (tenant_id, creada_por) REFERENCES usuario (tenant_id, id)
);

CREATE TABLE franquicia_contrato (
  id                 BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id          BIGINT NOT NULL REFERENCES empresa(id),
  matriz_empresa_id  BIGINT NOT NULL REFERENCES empresa(id),
  matriz_nombre      TEXT NOT NULL,
  comparte_reportes  BOOLEAN NOT NULL,
  aceptado_por       BIGINT NOT NULL,
  aceptado_en        TIMESTAMPTZ NOT NULL DEFAULT now(),
  carta_numero       INTEGER,
  carta_adoptada_en  TIMESTAMPTZ,
  terminado_en       TIMESTAMPTZ,
  terminado_motivo   TEXT,
  CONSTRAINT ck_contrato_otra_empresa CHECK (matriz_empresa_id <> tenant_id),
  CONSTRAINT ck_contrato_terminado CHECK ((terminado_en IS NULL) = (terminado_motivo IS NULL)),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, aceptado_por) REFERENCES usuario (tenant_id, id)
);
CREATE UNIQUE INDEX ux_contrato_vigente ON franquicia_contrato (tenant_id) WHERE terminado_en IS NULL;

CREATE TABLE regalia (
  id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  red_id           BIGINT NOT NULL,
  desde            DATE NOT NULL,
  hasta            DATE NOT NULL,
  venta_neta_cent  BIGINT NOT NULL,
  regalia_bp       INTEGER NOT NULL,
  marketing_bp     INTEGER NOT NULL,
  regalia_cent     BIGINT NOT NULL,
  marketing_cent   BIGINT NOT NULL,
  ruc              CHAR(11) NOT NULL,
  razon_social     TEXT NOT NULL,
  preparada_por    BIGINT NOT NULL,
  preparada_en     TIMESTAMPTZ NOT NULL DEFAULT now(),
  comprobante_id   UUID,
  anulada_en       TIMESTAMPTZ,
  anulada_por      BIGINT,
  anulada_motivo   TEXT,
  CONSTRAINT ck_regalia_periodo CHECK (hasta >= desde),
  CONSTRAINT ck_regalia_importes CHECK (regalia_cent >= 0 AND marketing_cent >= 0),
  CONSTRAINT ck_regalia_anulada CHECK ((anulada_en IS NULL) = (anulada_motivo IS NULL)),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, red_id) REFERENCES red_franquicia (tenant_id, id),
  FOREIGN KEY (tenant_id, preparada_por) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, anulada_por) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, comprobante_id) REFERENCES comprobante (tenant_id, id)
);
CREATE UNIQUE INDEX ux_regalia_periodo ON regalia (tenant_id, red_id, desde) WHERE anulada_en IS NULL;

CREATE TABLE carta_maestra (
  id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id      BIGINT NOT NULL REFERENCES empresa(id),
  numero         INTEGER NOT NULL,
  contenido      JSONB NOT NULL,
  publicada_por  BIGINT NOT NULL,
  publicada_en   TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, numero),
  FOREIGN KEY (tenant_id, publicada_por) REFERENCES usuario (tenant_id, id)
);

CREATE TABLE carta_maestra_excepcion (
  id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  red_id           BIGINT NOT NULL,
  producto_id      BIGINT NOT NULL,
  tipo             TEXT NOT NULL CHECK (tipo IN ('precio','no_se_ofrece')),
  precio_cent      BIGINT CHECK (precio_cent >= 0),
  autorizada_por   BIGINT NOT NULL,
  autorizada_en    TIMESTAMPTZ NOT NULL DEFAULT now(),
  retirada_en      TIMESTAMPTZ,
  retirada_por     BIGINT,
  retirada_motivo  TEXT,
  CONSTRAINT ck_excepcion_precio CHECK ((tipo = 'precio') = (precio_cent IS NOT NULL)),
  CONSTRAINT ck_excepcion_retirada CHECK ((retirada_en IS NULL) = (retirada_motivo IS NULL)),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, red_id) REFERENCES red_franquicia (tenant_id, id),
  FOREIGN KEY (tenant_id, producto_id) REFERENCES producto (tenant_id, id),
  FOREIGN KEY (tenant_id, autorizada_por) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, retirada_por) REFERENCES usuario (tenant_id, id)
);
CREATE UNIQUE INDEX ux_excepcion_vigente ON carta_maestra_excepcion (tenant_id, red_id, producto_id) WHERE retirada_en IS NULL;

CREATE TABLE carta_adoptada (
  id                 BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id          BIGINT NOT NULL REFERENCES empresa(id),
  matriz_empresa_id  BIGINT NOT NULL REFERENCES empresa(id),
  tipo               TEXT NOT NULL CHECK (tipo IN ('categoria','grupo','opcion','producto')),
  origen_id          BIGINT NOT NULL,
  propio_id          BIGINT NOT NULL,
  UNIQUE (tenant_id, matriz_empresa_id, tipo, origen_id)
);

ALTER TABLE lote_produccion
  ADD COLUMN costo_unit_mc BIGINT,
  ADD COLUMN produccion_id UUID,
  ADD COLUMN registrado_por BIGINT,
  ADD FOREIGN KEY (tenant_id, registrado_por) REFERENCES usuario (tenant_id, id);
CREATE INDEX ix_lote_local ON lote_produccion (tenant_id, local_id, producido_en);
CREATE INDEX ix_lote_insumo ON lote_produccion (tenant_id, insumo_id);

ALTER TABLE pedido_central
  ADD COLUMN pedido_por BIGINT,
  ADD COLUMN despachado_por BIGINT,
  ADD COLUMN nota TEXT,
  ADD COLUMN diferencia_nota TEXT,
  ADD COLUMN anulado_en TIMESTAMPTZ,
  ADD COLUMN anulado_por BIGINT,
  ADD COLUMN anulado_motivo TEXT,
  ADD CONSTRAINT ck_pedido_central_locales CHECK (local_origen_id <> central_id),
  ADD CONSTRAINT ck_pedido_central_anulado CHECK ((anulado_en IS NULL) = (anulado_motivo IS NULL) AND (anulado_en IS NULL OR estado = 'pedido')),
  ADD FOREIGN KEY (tenant_id, pedido_por) REFERENCES usuario (tenant_id, id),
  ADD FOREIGN KEY (tenant_id, despachado_por) REFERENCES usuario (tenant_id, id),
  ADD FOREIGN KEY (tenant_id, anulado_por) REFERENCES usuario (tenant_id, id);
CREATE INDEX ix_pedido_central_origen ON pedido_central (tenant_id, local_origen_id, pedido_en);
CREATE INDEX ix_pedido_central_central ON pedido_central (tenant_id, central_id, pedido_en);

ALTER TABLE pedido_central_linea
  ADD COLUMN costo_unit_mc BIGINT,
  ADD CONSTRAINT ck_pedido_central_cantidades CHECK (pedido_mil >= 0 AND despachado_mil >= 0 AND recibido_mil >= 0);
CREATE INDEX ix_pedido_central_linea ON pedido_central_linea (tenant_id, pedido_id);
CREATE INDEX ix_pedido_central_lote ON pedido_central_linea (tenant_id, lote_id) WHERE lote_id IS NOT NULL;

DO $$
DECLARE t text;
BEGIN
  FOREACH t IN ARRAY ARRAY['franquicia_invitacion','franquicia_contrato','regalia','carta_maestra','carta_maestra_excepcion','carta_adoptada'] LOOP
    EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY', t);
    EXECUTE format('ALTER TABLE %I FORCE ROW LEVEL SECURITY', t);
    EXECUTE format($p$CREATE POLICY aislamiento_tenant ON %I
      USING (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)
      WITH CHECK (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)$p$, t);
  END LOOP;
END $$;
