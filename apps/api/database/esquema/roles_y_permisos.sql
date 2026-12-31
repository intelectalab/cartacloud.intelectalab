DO $$
BEGIN
  IF EXISTS (SELECT FROM rol_capacidad) OR EXISTS (SELECT FROM usuario_local) THEN
    RAISE EXCEPTION 'Hay permisos guardados: esta migración los perdería';
  END IF;
END $$;

ALTER TABLE capacidad ADD COLUMN alcance TEXT;
UPDATE capacidad SET alcance = CASE
  WHEN codigo IN ('catalogo.editar', 'receta.editar', 'receta.exportar', 'rol.gestionar', 'datos.exportar', 'cadena.comparar', 'franquicia.gestionar', 'cocina_central.gestionar') THEN 'empresa'
  WHEN codigo IN ('precio.editar', 'receta.ver', 'receta.ver_costo', 'reporte.operativo', 'reporte.financiero', 'dispositivo.registrar', 'configuracion.editar', 'usuario.gestionar') THEN 'ambos'
  ELSE 'local'
END;
ALTER TABLE capacidad ALTER COLUMN alcance SET NOT NULL, ADD CONSTRAINT ck_capacidad_alcance CHECK (alcance IN ('local','empresa','ambos'));

ALTER TABLE usuario ADD COLUMN desactivado_por BIGINT, ADD COLUMN desactivado_motivo TEXT,
  ADD FOREIGN KEY (tenant_id, desactivado_por) REFERENCES usuario (tenant_id, id);

ALTER TABLE rol DROP CONSTRAINT rol_tenant_id_nombre_key,
  ADD COLUMN archivado_en TIMESTAMPTZ, ADD COLUMN archivado_por BIGINT, ADD COLUMN archivado_motivo TEXT,
  ADD CONSTRAINT ck_rol_topes CHECK (tope_descuento_bp BETWEEN 0 AND 10000 AND tope_cortesia_cent >= 0 AND tope_faltante_cent >= 0),
  ADD CONSTRAINT ck_rol_archivado CHECK ((archivado_en IS NULL) = (archivado_motivo IS NULL)),
  ADD FOREIGN KEY (tenant_id, archivado_por) REFERENCES usuario (tenant_id, id);
CREATE UNIQUE INDEX ux_rol_nombre ON rol (tenant_id, lower(btrim(nombre))) WHERE archivado_en IS NULL;
CREATE FUNCTION rol_de_fabrica_fijo() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  RAISE EXCEPTION 'Un rol no cambia entre propio y de fábrica';
END $$;
CREATE TRIGGER tg_rol_de_fabrica_fijo BEFORE UPDATE ON rol
  FOR EACH ROW WHEN (OLD.de_fabrica IS DISTINCT FROM NEW.de_fabrica) EXECUTE FUNCTION rol_de_fabrica_fijo();

DROP TABLE rol_capacidad;
DROP TABLE usuario_local;
CREATE TABLE rol_capacidad (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  rol_id          BIGINT NOT NULL,
  capacidad       TEXT   NOT NULL REFERENCES capacidad(codigo),
  otorgada_en     TIMESTAMPTZ NOT NULL DEFAULT now(),
  otorgada_por    BIGINT,
  retirada_en     TIMESTAMPTZ,
  retirada_por    BIGINT,
  retirada_motivo TEXT,
  CONSTRAINT ck_rol_capacidad_retiro CHECK ((retirada_en IS NULL) = (retirada_motivo IS NULL)),
  FOREIGN KEY (tenant_id, rol_id) REFERENCES rol (tenant_id, id),
  FOREIGN KEY (tenant_id, otorgada_por) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, retirada_por) REFERENCES usuario (tenant_id, id)
);
CREATE UNIQUE INDEX ux_rol_capacidad_vigente ON rol_capacidad (tenant_id, rol_id, capacidad) WHERE retirada_en IS NULL;

CREATE TABLE usuario_local (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  usuario_id      BIGINT NOT NULL,
  local_id        BIGINT,
  rol_id          BIGINT NOT NULL,
  otorgada_en     TIMESTAMPTZ NOT NULL DEFAULT now(),
  otorgada_por    BIGINT,
  retirada_en     TIMESTAMPTZ,
  retirada_por    BIGINT,
  retirada_motivo TEXT,
  CONSTRAINT ck_usuario_local_retiro CHECK ((retirada_en IS NULL) = (retirada_motivo IS NULL)),
  FOREIGN KEY (tenant_id, usuario_id) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, rol_id) REFERENCES rol (tenant_id, id),
  FOREIGN KEY (tenant_id, otorgada_por) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, retirada_por) REFERENCES usuario (tenant_id, id)
);
CREATE UNIQUE INDEX ux_usuario_local_vigente ON usuario_local (tenant_id, usuario_id, local_id) NULLS NOT DISTINCT WHERE retirada_en IS NULL;
CREATE INDEX ix_usuario_local_rol ON usuario_local (tenant_id, rol_id) WHERE retirada_en IS NULL;

ALTER TABLE rol_capacidad ENABLE ROW LEVEL SECURITY;
ALTER TABLE rol_capacidad FORCE ROW LEVEL SECURITY;
CREATE POLICY aislamiento_tenant ON rol_capacidad
  USING (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)
  WITH CHECK (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint);

ALTER TABLE usuario_local ENABLE ROW LEVEL SECURITY;
ALTER TABLE usuario_local FORCE ROW LEVEL SECURITY;
CREATE POLICY aislamiento_tenant ON usuario_local
  USING (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)
  WITH CHECK (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint);
